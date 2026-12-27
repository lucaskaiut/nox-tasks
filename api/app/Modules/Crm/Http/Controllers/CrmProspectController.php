<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Http\Resources\CrmLeadResource;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Services\CrmProspectService;
use App\Modules\Shared\Http\Controllers\ApiController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Lista de prospecção por WhatsApp. O envio é feito por uma pessoa; aqui fica só a fila e o registro.
 */
class CrmProspectController extends ApiController
{
    public function __construct(
        private readonly CrmProspectService $prospects,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'queue' => ['nullable', Rule::in(['pending', 'sent', 'discarded'])],
            'segment' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $queue = $filters['queue'] ?? 'pending';

        $query = $this->queue($queue)->with(['stage', 'assignee', 'client', 'project', 'tags']);
        // Pendentes saem na ordem de chegada; o resto, do mais recente para o mais antigo.
        $queue === 'pending'
            ? $query->oldest('created_at')->oldest('id')
            : $query->latest($queue === 'sent' ? 'whatsapp_sent_at' : 'stage_changed_at')->latest('id');

        foreach (['segment', 'city'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['search'])) {
            $term = '%'.trim($filters['search']).'%';
            $query->where(fn (Builder $q) => $q->where('company_name', 'like', $term)
                ->orWhere('name', 'like', $term)
                ->orWhere('phone', 'like', $term));
        }

        return $this->paginated(CrmLeadResource::collection($query->paginate((int) ($filters['per_page'] ?? 20))));
    }

    public function summary(): JsonResponse
    {
        $options = fn (string $field) => $this->base()->whereNotNull($field)->distinct()->orderBy($field)->pluck($field);

        return $this->success([
            'pending' => $this->queue('pending')->count(),
            'sent' => $this->queue('sent')->count(),
            // O dia é o do Brasil, não o do servidor (UTC).
            'sent_today' => $this->base()->where('whatsapp_sent_at', '>=', now('America/Sao_Paulo')->startOfDay()->utc())->count(),
            'discarded' => $this->queue('discarded')->count(),
            'segments' => $options('segment'),
            'cities' => $options('city'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'prospects' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'prospects.*.company_name' => ['required', 'string', 'max:160'],
            'prospects.*.name' => ['nullable', 'string', 'max:160'],
            'prospects.*.phone' => ['required', 'string', 'max:40'],
            'prospects.*.email' => ['nullable', 'email', 'max:160'],
            'prospects.*.segment' => ['required', 'string', 'max:80'],
            'prospects.*.city' => ['required', 'string', 'max:80'],
            'prospects.*.website' => ['nullable', 'url:http,https', 'max:255'],
            'prospects.*.source_url' => ['required', 'url:http,https', 'max:500'],
            'prospects.*.notes' => ['nullable', 'string', 'max:5000'],
            'prospects.*.whatsapp_message' => ['nullable', 'string', 'max:2000'],
        ]);

        $result = $this->prospects->import($validated['prospects'], $request->user());

        return $this->created([
            'created' => CrmLeadResource::collection($result['created']),
            'skipped' => $result['skipped'],
        ], sprintf('%d adicionado(s), %d ignorado(s).', $result['created']->count(), count($result['skipped'])));
    }

    public function markSent(Request $request, CrmLead $lead): JsonResponse
    {
        $this->ensureProspect($lead);

        return $this->lead($this->prospects->markSent($lead, $request->user()), 'Envio registrado.');
    }

    public function undoSent(Request $request, CrmLead $lead): JsonResponse
    {
        $this->ensureProspect($lead);

        return $this->lead($this->prospects->undoSent($lead, $request->user()), 'Envio desfeito.');
    }

    public function discard(Request $request, CrmLead $lead): JsonResponse
    {
        $this->ensureProspect($lead);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:200']]);

        return $this->lead($this->prospects->discard($lead, $validated['reason'], $request->user()), 'Contato descartado.');
    }

    private function base(): Builder
    {
        return CrmLead::query()->where('source', CrmLead::SOURCE_WHATSAPP_PROSPECTING);
    }

    private function queue(string $queue): Builder
    {
        return match ($queue) {
            'pending' => $this->base()->whereNull('whatsapp_sent_at')->where('status', CrmStageOutcome::OPEN),
            'sent' => $this->base()->whereNotNull('whatsapp_sent_at')->where('status', '!=', CrmStageOutcome::LOST),
            'discarded' => $this->base()->where('status', CrmStageOutcome::LOST),
        };
    }

    private function ensureProspect(CrmLead $lead): void
    {
        abort_unless($lead->source === CrmLead::SOURCE_WHATSAPP_PROSPECTING, 404);
    }

    private function lead(CrmLead $lead, string $message): JsonResponse
    {
        return $this->success(CrmLeadResource::make($lead->load(['stage', 'assignee', 'client', 'project', 'tags'])), $message);
    }
}
