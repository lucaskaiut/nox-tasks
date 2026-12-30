<?php

namespace App\Modules\Integrations\Http\Controllers;

use App\Modules\Crm\Services\CrmWhatsAppInboundService;
use App\Modules\Shared\Http\Controllers\ApiController;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Support\Facades\TenantContext;
use App\Modules\Workspace\Services\WhatsAppInboundTriageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Consumidor assinado (HMAC-SHA256) de eventos WhatsApp enviados pelo Falow.
 */
class WhatsAppInboundEventController extends ApiController
{
    public function __construct(
        private readonly WhatsAppInboundTriageService $triage,
        private readonly CrmWhatsAppInboundService $crmWhatsApp,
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
            ?: config('services.whatsapp_inbound.default_tenant_uuid', '')));

        if ($tenantUuid === '') {
            return response()->json([
                'success' => false,
                'message' => 'Tenant não informado para evento WhatsApp.',
            ], 422);
        }

        $tenant = Tenant::query()->where('uuid', $tenantUuid)->first();
        if (! $tenant) {
            return response()->json([
                'success' => false,
                'message' => 'Tenant não encontrado.',
            ], 404);
        }

        $validated = $request->validate([
            'event' => ['required', 'string', 'in:whatsapp.message.received,whatsapp.message.echo,whatsapp.message.status,whatsapp.media.ready'],
            'data' => ['required', 'array'],
            'data.contact.phone' => ['required_unless:event,whatsapp.message.status', 'nullable', 'string', 'max:40'],
            'data.contact.name' => ['nullable', 'string', 'max:160'],
            'data.message.id' => ['required', 'string', 'max:191'],
            'data.message.internal_id' => ['nullable'],
            'data.message.direction' => ['nullable', 'string', 'max:20'],
            'data.message.error' => ['nullable'],
            'data.message.type' => ['nullable', 'string', 'max:40'],
            'data.message.text' => ['nullable', 'string', 'max:10000'],
            'data.message.status' => ['nullable', 'string', 'max:40'],
            'data.message.timestamp' => ['nullable', 'string', 'max:64'],
            'data.account.phone_number_id' => ['nullable', 'string', 'max:64'],
            'data.media' => ['nullable', 'array'],
            'data.media.type' => ['nullable', 'string', 'max:40'],
            'data.media.mime_type' => ['nullable', 'string', 'max:120'],
            'data.media.filename' => ['nullable', 'string', 'max:255'],
            'data.media.download_url' => ['nullable', 'url', 'max:2000'],
            'data.media.transcription' => ['nullable', 'string', 'max:20000'],
        ]);

        TenantContext::set($tenant);

        // O número comercial alimenta o CRM; os demais seguem para a triagem.
        $phoneNumberId = $validated['data']['account']['phone_number_id'] ?? null;
        $result = $this->crmWhatsApp->handles($phoneNumberId)
            ? $this->crmWhatsApp->handleEvent($validated['event'], $validated['data'])
            : $this->triage->handleEvent($validated['event'], $validated['data']);

        return response()->json([
            'success' => true,
            'message' => $result['idempotent']
                ? 'Evento já processado (idempotente).'
                : 'Evento WhatsApp processado com sucesso.',
            'data' => [
                'action' => $result['action'],
                'lead_id' => ($result['lead'] ?? null)?->uuid,
                'task_id' => $result['task']?->uuid,
                'project_id' => $result['task']?->project?->uuid,
                'assignee_id' => $result['task']?->assignee?->uuid,
                'comment_id' => $result['comment']?->uuid,
                'attachment_id' => $result['attachment']?->uuid,
            ],
            'meta' => [
                'idempotent' => $result['idempotent'],
            ],
        ], 200);
    }

    private function hasValidSignature(Request $request): bool
    {
        $secret = (string) config('services.whatsapp_inbound.secret', '');
        if ($secret === '') {
            return false;
        }

        $header = trim((string) ($request->header('X-Webhook-Signature') ?: $request->header('X-Nox-Signature', '')));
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
