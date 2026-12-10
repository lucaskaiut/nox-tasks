<?php

namespace App\Modules\Finance\Console\Commands;

use App\Modules\Finance\Services\FinanceRecurrenceGenerationService;
use Illuminate\Console\Command;

class GenerateFinanceRecurrencesCommand extends Command
{
    protected $signature = 'finance:generate-recurrences
        {--competence= : Competência no formato YYYY-MM (padrão: mês atual)}
        {--tenant= : ID interno do tenant (opcional)}';

    protected $description = 'Gera lançamentos financeiros a partir das recorrências ativas de forma idempotente.';

    public function handle(FinanceRecurrenceGenerationService $service): int
    {
        $competence = $this->option('competence');
        $tenantOption = $this->option('tenant');
        $tenantId = $tenantOption !== null && $tenantOption !== '' ? (int) $tenantOption : null;

        if ($competence !== null && $competence !== '' && ! preg_match('/^\d{4}-\d{2}$/', $competence)) {
            $this->error('Formato de competência inválido. Use YYYY-MM.');

            return self::FAILURE;
        }

        $result = $service->generateForCompetence(
            ($competence !== null && $competence !== '') ? $competence : null,
            $tenantId,
        );

        $this->info(sprintf(
            'Competência %s: %d lançamento(s) criado(s), %d ignorado(s).',
            $result['competence'],
            $result['created'],
            $result['skipped'],
        ));

        return self::SUCCESS;
    }
}
