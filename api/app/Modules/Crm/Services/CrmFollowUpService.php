<?php

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Enums\CrmActivityType;
use App\Modules\Crm\Models\CrmFollowUp;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regras dos follow-ups do CRM, usadas pela API e pelo MCP.
 */
class CrmFollowUpService
{
    /** Fuso das datas informadas sem deslocamento (ex.: "2026-12-30 17:00"). */
    public const TIMEZONE = 'America/Sao_Paulo';

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<CrmFollowUp>
     */
    public function query(array $filters): Builder
    {
        $pending = $filters['pending'] ?? null;

        return CrmFollowUp::query()
            ->with(['lead.stage', 'assignee'])
            // Lead removido não tem mais o que acompanhar.
            ->whereHas('lead', fn ($q) => $q->when($filters['lead_id'] ?? null, fn ($q, $id) => $q->where('uuid', $id)))
            ->when($filters['assigned_to'] ?? null, fn ($q, $id) => $q->whereHas('assignee', fn ($q) => $q->where('uuid', $id)))
            ->when($pending !== null, fn ($q) => $pending ? $q->whereNull('completed_at') : $q->whereNotNull('completed_at'))
            ->when(! empty($filters['overdue']), fn ($q) => $q->whereNull('completed_at')->where('due_at', '<', now()))
            ->when($filters['due_from'] ?? null, fn ($q, $date) => $q->where('due_at', '>=', $this->date($date)))
            ->when($filters['due_until'] ?? null, fn ($q, $date) => $q->where('due_at', '<=', $this->date($date, endOfDay: true)))
            ->when(
                $pending !== null && ! $pending,
                fn ($q) => $q->orderByDesc('completed_at'),
                fn ($q) => $q->orderBy('due_at'),
            )
            ->orderBy('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(CrmLead $lead, array $data, ?User $actor): CrmFollowUp
    {
        $assigneeId = $this->assigneeId($data['assigned_to'] ?? null);

        return DB::transaction(function () use ($lead, $data, $actor, $assigneeId): CrmFollowUp {
            $followUp = CrmFollowUp::create([
                'lead_id' => $lead->id,
                'assigned_to' => $assigneeId,
                'created_by' => $actor?->id,
                'title' => $data['title'],
                'notes' => $data['notes'] ?? null,
                'due_at' => $this->date($data['due_at']),
            ]);

            $this->log($lead, $actor, "Follow-up agendado: {$followUp->title}.");

            return $followUp->load(['lead.stage', 'assignee']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CrmFollowUp $followUp, array $data, ?User $actor): CrmFollowUp
    {
        $changes = array_intersect_key($data, array_flip(['title', 'notes']));

        if (array_key_exists('due_at', $data)) {
            $changes['due_at'] = $this->date($data['due_at']);

            if (! $changes['due_at']->equalTo($followUp->due_at)) {
                $changes['notified_at'] = null;
            }
        }
        if (array_key_exists('assigned_to', $data)) {
            $changes['assigned_to'] = $this->assigneeId($data['assigned_to']);
        }

        $completing = ($data['completed'] ?? false) && $followUp->completed_at === null;
        if ($completing) {
            $changes['completed_at'] = now();
        } elseif (array_key_exists('completed', $data) && ! $data['completed']) {
            $changes['completed_at'] = null;
            if ($followUp->sending_at !== null) {
                // Já saiu pelo SDR: reaberto, é de uma pessoa e não é enviado de novo.
                $changes = [...$changes, 'kind' => null, 'sending_at' => null, 'message_id' => null];
            }
        }

        return DB::transaction(function () use ($followUp, $changes, $completing, $actor): CrmFollowUp {
            $followUp->update($changes);
            $followUp->load(['lead.stage', 'assignee']);

            if ($completing && $followUp->lead !== null) {
                $this->log($followUp->lead, $actor, "Follow-up concluído: {$followUp->title}.");
            }

            return $followUp;
        });
    }

    private function log(CrmLead $lead, ?User $actor, string $body): void
    {
        CrmLeadActivity::create([
            'lead_id' => $lead->id,
            'user_id' => $actor?->id,
            'type' => CrmActivityType::FOLLOW_UP,
            'body' => $body,
        ]);
        $lead->update(['last_activity_at' => now()]);
    }

    private function assigneeId(?string $uuid): ?int
    {
        if ($uuid === null || $uuid === '') {
            return null;
        }

        return User::query()->where('uuid', $uuid)->value('id')
            ?? throw ValidationException::withMessages(['assigned_to' => ['Responsável não encontrado neste tenant.']]);
    }

    /**
     * Converte para UTC, o fuso do banco. Sem deslocamento na entrada, vale o horário de Brasília.
     */
    private function date(string $value, bool $endOfDay = false): CarbonImmutable
    {
        $date = CarbonImmutable::parse($value, self::TIMEZONE);

        if ($endOfDay && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            $date = $date->endOfDay();
        }

        return $date->utc();
    }
}
