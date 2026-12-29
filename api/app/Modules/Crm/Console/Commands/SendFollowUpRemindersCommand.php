<?php

namespace App\Modules\Crm\Console\Commands;

use App\Modules\Crm\Services\CrmFollowUpReminderService;
use Illuminate\Console\Command;

class SendFollowUpRemindersCommand extends Command
{
    protected $signature = 'crm:send-follow-up-reminders';

    protected $description = 'Avisa os responsáveis sobre follow-ups do CRM que chegaram na hora.';

    public function handle(CrmFollowUpReminderService $service): int
    {
        $this->info("{$service->sendDue()} aviso(s) enviado(s).");

        return self::SUCCESS;
    }
}
