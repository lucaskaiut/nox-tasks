<?php

namespace App\Modules\Crm\Console\Commands;

use App\Modules\Crm\Models\CrmSdrSetting;
use App\Modules\Crm\Services\CrmSdrService;
use App\Modules\Tenant\Support\CurrentTenant;
use Illuminate\Console\Command;

class RescueSdrCommand extends Command
{
    protected $signature = 'crm:rescue-sdr';

    protected $description = 'Passa para a equipe as respostas do SDR que pararam no meio ou não tiveram a entrega confirmada.';

    public function handle(CrmSdrService $service, CurrentTenant $tenant): int
    {
        $rescued = 0;

        CrmSdrSetting::query()->withoutTenancy()->with('tenant')->get()->each(function (CrmSdrSetting $setting) use ($service, $tenant, &$rescued): void {
            $previous = $tenant->tenant();
            $tenant->set($setting->tenant);
            try {
                $rescued += $service->rescue();
            } finally {
                $previous === null ? $tenant->forget() : $tenant->set($previous);
            }
        });
        $this->info("{$rescued} conversa(s) passada(s) para a equipe.");

        return self::SUCCESS;
    }
}
