<?php

namespace App\Modules\Crm\Console\Commands;

use App\Modules\Crm\Services\CrmWhatsAppSyncService;
use Illuminate\Console\Command;

class SyncCrmWhatsAppCommand extends Command
{
    protected $signature = 'crm:sync-whatsapp';

    protected $description = 'Recupera mensagens do WhatsApp comercial cujo aviso se perdeu.';

    public function handle(CrmWhatsAppSyncService $service): int
    {
        $this->info("{$service->syncAll()} mensagem(ns) recuperada(s).");

        return self::SUCCESS;
    }
}
