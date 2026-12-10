<?php

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmPipelineStage;

class CrmFunnelReportService
{
    /**
     * Gera o relatório de funil com contagem, valor em pipeline e taxa de
     * conversão por etapa no tenant atual.
     *
     * @return array<string, mixed>
     */
    public function generate(): array
    {
        $stages = CrmPipelineStage::query()
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $leads = CrmLead::query()
            ->select(['id', 'stage_id', 'status', 'estimated_value', 'client_id'])
            ->get();

        $totalLeads = $leads->count();
        $openLeads = $leads->whereIn('status', [CrmStageOutcome::OPEN, CrmStageOutcome::QUALIFIED])->count();
        $wonLeads = $leads->where('status', CrmStageOutcome::WON)->count();
        $lostLeads = $leads->where('status', CrmStageOutcome::LOST)->count();
        $convertedLeads = $leads->whereNotNull('client_id')->count();

        $pipelineValue = (float) $leads
            ->whereIn('status', [CrmStageOutcome::OPEN, CrmStageOutcome::QUALIFIED])
            ->sum(fn (CrmLead $lead) => (float) ($lead->estimated_value ?? 0));

        $wonValue = (float) $leads
            ->where('status', CrmStageOutcome::WON)
            ->sum(fn (CrmLead $lead) => (float) ($lead->estimated_value ?? 0));

        $stageStats = $stages->map(function (CrmPipelineStage $stage) use ($leads, $totalLeads): array {
            $stageLeads = $leads->where('stage_id', $stage->id);
            $count = $stageLeads->count();
            $value = (float) $stageLeads->sum(fn (CrmLead $lead) => (float) ($lead->estimated_value ?? 0));

            return [
                'stage_id' => $stage->uuid,
                'name' => $stage->name,
                'color' => $stage->color,
                'outcome' => $stage->outcome->value,
                'position' => $stage->position,
                'leads_count' => $count,
                'total_value' => round($value, 2),
                'share_rate' => $totalLeads > 0 ? round(($count / $totalLeads) * 100, 2) : 0.0,
            ];
        })->values()->all();

        $conversionRate = $totalLeads > 0 ? round(($wonLeads / $totalLeads) * 100, 2) : 0.0;

        return [
            'summary' => [
                'total_leads' => $totalLeads,
                'open_leads' => $openLeads,
                'won_leads' => $wonLeads,
                'lost_leads' => $lostLeads,
                'converted_leads' => $convertedLeads,
                'pipeline_value' => round($pipelineValue, 2),
                'won_value' => round($wonValue, 2),
                'conversion_rate' => $conversionRate,
            ],
            'stages' => $stageStats,
        ];
    }
}
