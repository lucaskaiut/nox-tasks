<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Enums\CrmActivityType;
use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Http\Resources\CrmLeadResource;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Crm\Services\CrmInboundLeadNotificationService;
use App\Modules\Shared\Http\Controllers\ApiController;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Support\Facades\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Captação de leads inbound via webhook assinado com HMAC (ex.: nox-cms -> nox-tasks).
 * Idempotente por (tenant_id, external_ref) e preserva a atribuição original.
 */
class CrmInboundLeadController extends ApiController
{
    public function __construct(
        private readonly CrmInboundLeadNotificationService $notificationService,
    ) {}

    public function store(Request $request): JsonResponse
    {
        if (! $this->hasValidSignature($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Assinatura HMAC inválida ou ausente.',
            ], 401);
        }

        $tenantUuid = trim((string) ($request->header('X-Nox-Tenant')
            ?: $request->input('tenant_id')
            ?: config('services.crm_inbound.default_tenant_uuid', '')));

        if ($tenantUuid === '') {
            return response()->json([
                'success' => false,
                'message' => 'Tenant não informado para captação inbound.',
            ], 422);
        }

        $tenant = Tenant::query()->where('uuid', $tenantUuid)->first();
        if (! $tenant) {
            return response()->json([
                'success' => false,
                'message' => 'Tenant não encontrado.',
            ], 404);
        }

        $data = $request->validate([
            'external_ref' => ['required', 'string', 'max:120'],
            'name' => ['nullable', 'string', 'max:160'],
            'company_name' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email:rfc', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'source' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'estimated_value' => ['nullable', 'numeric', 'min:0'],
            'attribution' => ['nullable', 'array'],
            'attribution.channel' => ['nullable', 'string', 'max:40'],
            'attribution.utm_source' => ['nullable', 'string', 'max:160'],
            'attribution.utm_medium' => ['nullable', 'string', 'max:160'],
            'attribution.utm_campaign' => ['nullable', 'string', 'max:160'],
            'attribution.utm_term' => ['nullable', 'string', 'max:160'],
            'attribution.utm_content' => ['nullable', 'string', 'max:160'],
            'attribution.gclid' => ['nullable', 'string', 'max:200'],
            'attribution.gbraid' => ['nullable', 'string', 'max:200'],
            'attribution.wbraid' => ['nullable', 'string', 'max:200'],
            'attribution.landing_path' => ['nullable', 'string', 'max:500'],
            'attribution.click_path' => ['nullable', 'string', 'max:500'],
            'attribution.post_slug' => ['nullable', 'string', 'max:255'],
            'attribution.post_title' => ['nullable', 'string', 'max:255'],
            'attribution.cta' => ['nullable', 'string', 'max:160'],
            'attribution.consent' => ['nullable', 'string', 'max:40'],
        ]);

        TenantContext::set($tenant);

        $existing = CrmLead::query()
            ->with(['stage', 'tags'])
            ->where('external_ref', $data['external_ref'])
            ->first();

        if ($existing) {
            return response()->json([
                'success' => true,
                'message' => 'Lead já registrado (idempotente).',
                'data' => (new CrmLeadResource($existing))->resolve(),
                'meta' => ['idempotent' => true],
            ], 200);
        }

        $attribution = array_filter(
            Arr::get($data, 'attribution', []),
            static fn ($v) => $v !== null && $v !== ''
        );

        $leadName = trim((string) ($data['name'] ?? ''));
        if ($leadName === '') {
            $leadName = trim((string) ($data['company_name'] ?? $data['email'] ?? $data['phone'] ?? $data['external_ref']));
        }

        try {
            $lead = DB::transaction(function () use ($data, $leadName, $attribution): CrmLead {
                $firstStage = CrmPipelineStage::query()
                    ->where('outcome', CrmStageOutcome::OPEN->value)
                    ->orderBy('position')
                    ->first();

                $now = now();

                $lead = CrmLead::create([
                    'stage_id' => $firstStage?->id,
                    'name' => $leadName,
                    'company_name' => $data['company_name'] ?? null,
                    'email' => $data['email'] ?? null,
                    'phone' => $data['phone'] ?? null,
                    'source' => $data['source'] ?? ($attribution['channel'] ?? 'nox-cms'),
                    'external_ref' => $data['external_ref'],
                    'status' => CrmStageOutcome::OPEN,
                    'estimated_value' => $data['estimated_value'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'attribution' => $attribution !== [] ? $attribution : null,
                    'stage_changed_at' => $now,
                    'last_activity_at' => $now,
                ]);

                CrmLeadActivity::create([
                    'lead_id' => $lead->id,
                    'type' => CrmActivityType::SYSTEM,
                    'body' => 'Lead captado via webhook inbound.',
                    'meta' => array_filter([
                        'external_ref' => $lead->external_ref,
                        'source' => $lead->source,
                        'attribution' => $lead->attribution,
                    ]),
                ]);

                return $lead->load(['stage', 'tags']);
            });
        } catch (UniqueConstraintViolationException) {
            // Condição de corrida: outro request simultâneo criou o mesmo external_ref.
            $existing = CrmLead::query()
                ->with(['stage', 'tags'])
                ->where('external_ref', $data['external_ref'])
                ->firstOrFail();

            return response()->json([
                'success' => true,
                'message' => 'Lead já registrado (idempotente).',
                'data' => (new CrmLeadResource($existing))->resolve(),
                'meta' => ['idempotent' => true],
            ], 200);
        }

        $this->notificationService->notifyLeadCreated($lead);

        return $this->created(
            (new CrmLeadResource($lead))->resolve(),
            'Lead inbound registrado com sucesso.'
        );
    }

    private function hasValidSignature(Request $request): bool
    {
        $secret = (string) config('services.crm_inbound.secret', '');
        if ($secret === '') {
            return false;
        }

        $header = trim((string) $request->header('X-Nox-Signature', ''));
        if ($header === '') {
            return false;
        }

        $provided = str_starts_with($header, 'sha256=')
            ? substr($header, 7)
            : $header;

        if ($provided === '') {
            return false;
        }

        $expected = hash_hmac('sha256', (string) $request->getContent(), $secret);

        return hash_equals($expected, $provided);
    }
}
