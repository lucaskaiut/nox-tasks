<?php

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Enums\CrmActivityType;
use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Enums\ClientStatus;
use App\Modules\Workspace\Enums\ProjectStatus;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CrmLeadConversionService
{
    /**
     * Converte um lead em Client e Project no mesmo tenant de forma atômica,
     * gravando client_id/project_id no lead e bloqueando dupla conversão.
     *
     * @param  array<string, mixed>  $payload
     * @return array{lead: CrmLead, client: Client, project: Project}
     */
    public function convert(CrmLead $lead, User $actor, array $payload = []): array
    {
        return DB::transaction(function () use ($lead, $actor, $payload): array {
            /** @var CrmLead $lockedLead */
            $lockedLead = CrmLead::query()
                ->whereKey($lead->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedLead->isConverted()) {
                throw ValidationException::withMessages([
                    'lead' => ['Este lead já foi convertido em cliente e projeto.'],
                ]);
            }

            $clientName = trim((string) ($payload['client_name'] ?? $lockedLead->company_name ?: $lockedLead->name));
            $projectName = trim((string) ($payload['project_name'] ?? "Projeto — {$clientName}"));

            $client = Client::create([
                'name' => $clientName,
                'email' => $payload['client_email'] ?? $lockedLead->email,
                'phone' => $payload['client_phone'] ?? $lockedLead->phone,
                'notes' => $payload['client_notes'] ?? $lockedLead->notes,
                'status' => ClientStatus::ACTIVE,
            ]);

            $project = new Project([
                'name' => $projectName,
                'description' => $payload['project_description'] ?? $lockedLead->notes,
                'status' => ProjectStatus::PLANNING,
            ]);
            $project->client_id = $client->id;
            $project->created_by = $actor->id;
            $project->save();

            $wonStage = CrmPipelineStage::query()
                ->where('outcome', CrmStageOutcome::WON->value)
                ->orderBy('position')
                ->first();

            $now = now();
            $lockedLead->client_id = $client->id;
            $lockedLead->project_id = $project->id;
            $lockedLead->status = CrmStageOutcome::WON;
            $lockedLead->converted_at = $now;
            $lockedLead->last_activity_at = $now;
            if ($wonStage !== null && $lockedLead->stage_id !== $wonStage->id) {
                $lockedLead->stage_id = $wonStage->id;
                $lockedLead->stage_changed_at = $now;
            }
            $lockedLead->save();

            CrmLeadActivity::create([
                'lead_id' => $lockedLead->id,
                'user_id' => $actor->id,
                'type' => CrmActivityType::CONVERTED,
                'body' => "Lead convertido em cliente \"{$client->name}\" e projeto \"{$project->name}\".",
                'meta' => [
                    'client_id' => $client->uuid,
                    'project_id' => $project->uuid,
                ],
            ]);

            $lockedLead->load(['stage', 'assignee', 'client', 'project', 'tags']);

            return [
                'lead' => $lockedLead,
                'client' => $client,
                'project' => $project,
            ];
        });
    }
}
