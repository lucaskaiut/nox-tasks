<?php

namespace App\Modules\Workspace\Console\Commands;

use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Support\Facades\TenantContext;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\Project;
use App\Modules\Workspace\Models\WhatsAppClientPhone;
use App\Modules\Workspace\Services\WhatsAppInboundTriageService;
use Illuminate\Console\Command;

class ImportWhatsAppPhoneMappingsCommand extends Command
{
    protected $signature = 'whatsapp:import-phone-mappings
        {path : Caminho para arquivo JSON com os mapeamentos exportados do Falow}
        {--tenant= : UUID do tenant no nox-tasks}';

    protected $description = 'Importa mapeamentos telefone -> cliente/projeto do Falow para whatsapp_client_phones';

    public function handle(): int
    {
        $path = (string) $this->argument('path');
        if (! is_file($path)) {
            $this->error("Arquivo não encontrado: {$path}");

            return self::FAILURE;
        }

        $tenantUuid = (string) ($this->option('tenant') ?: config('services.whatsapp_inbound.default_tenant_uuid', ''));
        $tenant = Tenant::query()->where('uuid', $tenantUuid)->first();
        if ($tenant === null) {
            $this->error("Tenant não encontrado: {$tenantUuid}");

            return self::FAILURE;
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            $this->error('JSON inválido.');

            return self::FAILURE;
        }

        TenantContext::set($tenant);

        $imported = 0;
        $skipped = 0;

        foreach ($decoded as $row) {
            if (! is_array($row)) {
                $skipped++;
                continue;
            }

            $phone = WhatsAppInboundTriageService::normalizePhone((string) ($row['phone'] ?? $row['contact_phone'] ?? ''));
            if ($phone === '') {
                $skipped++;
                continue;
            }

            $project = null;
            if (! empty($row['project_uuid'])) {
                $project = Project::query()->where('uuid', $row['project_uuid'])->first();
            }

            $client = null;
            if (! empty($row['client_uuid'])) {
                $client = Client::query()->where('uuid', $row['client_uuid'])->first();
            } elseif ($project !== null && $project->client_id !== null) {
                $client = $project->client;
            } elseif (! empty($row['client_name'])) {
                $client = Client::query()->where('name', $row['client_name'])->first();
            }

            if ($client === null) {
                $skipped++;
                continue;
            }

            WhatsAppClientPhone::query()->updateOrCreate(
                ['phone_normalized' => $phone],
                [
                    'client_id' => $client->getKey(),
                    'project_id' => $project?->getKey(),
                    'label' => $row['label'] ?? null,
                ],
            );

            $imported++;
        }

        $this->info("Importação concluída: {$imported} importados, {$skipped} ignorados.");

        return self::SUCCESS;
    }
}
