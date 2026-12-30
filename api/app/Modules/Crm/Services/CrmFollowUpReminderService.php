<?php

namespace App\Modules\Crm\Services;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Crm\Enums\SdrFollowUpKind;
use App\Modules\Crm\Models\CrmFollowUp;
use App\Modules\Notification\DTOs\NotificationMessage;
use App\Modules\Notification\Services\NotificationDispatcher;
use App\Modules\Tenant\Support\CurrentTenant;
use App\Modules\User\Models\User;
use Throwable;

/**
 * Avisa, uma única vez, quando chega a hora de um follow-up.
 */
class CrmFollowUpReminderService
{
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
        private readonly CurrentTenant $currentTenant,
    ) {}

    public function sendDue(): int
    {
        $sent = 0;

        CrmFollowUp::query()
            ->withoutTenancy()
            ->with('tenant')
            ->whereNull('completed_at')
            ->whereNull('notified_at')
            // Os que o SDR envia não pedem nada a ninguém.
            ->where(fn ($q) => $q->whereNull('kind')->orWhere('kind', SdrFollowUpKind::DECISION))
            ->where('due_at', '<=', now())
            ->whereHas('lead', fn ($q) => $q->withoutTenancy())
            ->orderBy('id')
            ->lazyById()
            ->each(function (CrmFollowUp $followUp) use (&$sent): void {
                $previous = $this->currentTenant->tenant();
                $this->currentTenant->set($followUp->tenant);

                try {
                    $sent += $this->send($followUp) ? 1 : 0;
                } catch (Throwable $e) {
                    // Um aviso com falha não impede os demais; a próxima execução tenta de novo.
                    $followUp->update(['notified_at' => null]);
                    report($e);
                } finally {
                    $previous === null ? $this->currentTenant->forget() : $this->currentTenant->set($previous);
                }
            });

        return $sent;
    }

    private function send(CrmFollowUp $followUp): bool
    {
        // Marca antes de enviar: duas execuções simultâneas não avisam em dobro.
        $claimed = CrmFollowUp::query()
            ->whereKey($followUp->getKey())
            ->whereNull('notified_at')
            ->update(['notified_at' => now()]);

        $recipient = $followUp->assigned_to !== null ? $followUp->assignee : $followUp->creator;

        if ($claimed === 0
            || ! $recipient instanceof User
            || $recipient->trashed()
            || ! $recipient->hasPermission(Permission::CRM_READ)) {
            return false;
        }

        $lead = $followUp->lead;

        $this->dispatcher->send(collect([$recipient]), new NotificationMessage(
            kind: 'crm_follow_up_due',
            title: 'Follow-up: '.($lead->company_name ?: $lead->name),
            body: $followUp->title,
            actionUrl: config('notifications.frontend_url')."/crm/leads/{$lead->uuid}",
            actionLabel: 'Abrir lead',
            data: ['lead_id' => $lead->uuid],
            tenantId: $followUp->tenant_id,
        ));

        return true;
    }
}
