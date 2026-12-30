<?php

namespace App\Modules\Ai\Console\Commands;

use App\Modules\Ai\Services\AiChannelService;
use Illuminate\Console\Command;

class WarnExpiringAiCredentialsCommand extends Command
{
    protected $signature = 'ai:warn-expiring-credentials';

    protected $description = 'Avisa quando a credencial de um canal de IA está perto de vencer.';

    public function handle(AiChannelService $service): int
    {
        $this->info("{$service->warnExpiring()} aviso(s) enviado(s).");

        return self::SUCCESS;
    }
}
