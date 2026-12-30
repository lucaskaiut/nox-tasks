<?php

namespace App\Modules\Crm\Jobs;

use App\Modules\Crm\Models\CrmFollowUp;
use App\Modules\Crm\Services\CrmSdrFollowUpSender;
use App\Modules\Tenant\Support\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Uma falha antes do envio volta na próxima rodada do agendador; durante o envio, vira aviso. */
class SendSdrFollowUp implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public readonly int $followUpId) {}

    public function handle(CrmSdrFollowUpSender $sender, CurrentTenant $tenant): void
    {
        $followUp = CrmFollowUp::query()->withoutTenancy()->with('tenant')->find($this->followUpId);
        if ($followUp === null) {
            return;
        }

        $previous = $tenant->tenant();
        $tenant->set($followUp->tenant);
        try {
            if ($followUp->lead !== null) {
                $sender->send($followUp);
            }
        } finally {
            $previous === null ? $tenant->forget() : $tenant->set($previous);
        }
    }
}
