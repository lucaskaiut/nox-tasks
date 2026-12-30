<?php

namespace App\Modules\Crm\Console\Commands;

use App\Modules\Crm\Models\CrmSdrSetting;
use App\Modules\Crm\Services\CrmSdrFollowUpSender;
use App\Modules\Tenant\Support\CurrentTenant;
use Illuminate\Console\Command;

class SendSdrFollowUpsCommand extends Command
{
    protected $signature = 'crm:send-sdr-follow-ups';

    protected $description = 'Envia os follow-ups do SDR que chegaram na hora.';

    public function handle(CrmSdrFollowUpSender $followUps, CurrentTenant $tenant): int
    {
        $sent = 0;

        CrmSdrSetting::query()->withoutTenancy()->with('tenant')->get()->each(function (CrmSdrSetting $setting) use ($followUps, $tenant, &$sent): void {
            $previous = $tenant->tenant();
            $tenant->set($setting->tenant);
            try {
                $sent += $followUps->dispatchDue();
            } finally {
                $previous === null ? $tenant->forget() : $tenant->set($previous);
            }
        });
        $this->info("{$sent} follow-up(s) na fila de envio.");

        return self::SUCCESS;
    }
}
