<?php

namespace App\Modules\Crm\Services;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmWhatsAppSetting;
use App\Modules\Notification\DTOs\NotificationMessage;
use App\Modules\Notification\Services\NotificationDispatcher;
use App\Modules\User\Models\User;
use Illuminate\Support\Str;
use Throwable;

/** Avisa o responsável pelo lead ou, sem responsável, quem recebe os avisos do número comercial. */
class CrmWhatsAppNotifier
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function send(CrmLead $lead, string $kind, string $title, string $body): void
    {
        try {
            $recipient = $lead->assignee ?? CrmWhatsAppSetting::query()->first()?->notifyUser;
            if (! $recipient instanceof User || $recipient->trashed() || ! $recipient->hasPermission(Permission::CRM_READ)) {
                return;
            }

            $this->dispatcher->send(collect([$recipient]), new NotificationMessage(
                kind: $kind,
                title: $title.': '.($lead->company_name ?: $lead->name),
                body: Str::limit($body, 200),
                actionUrl: config('notifications.frontend_url')."/crm/leads/{$lead->uuid}",
                actionLabel: 'Abrir lead',
                data: ['lead_id' => $lead->uuid],
                tenantId: $lead->tenant_id,
            ));
        } catch (Throwable $e) {
            // Falha no aviso não pode desfazer o que já foi gravado.
            report($e);
        }
    }
}
