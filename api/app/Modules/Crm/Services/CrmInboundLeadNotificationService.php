<?php

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\CrmLead;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Enums\ColumnKind;
use App\Modules\Workspace\Enums\TaskPriority;
use App\Modules\Workspace\Enums\Visibility;
use App\Modules\Workspace\Models\BoardColumn;
use App\Modules\Workspace\Models\Project;
use App\Modules\Workspace\Models\Task;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class CrmInboundLeadNotificationService
{
    public function notifyLeadCreated(CrmLead $lead): ?Task
    {
        $projectUuid = trim((string) config('services.crm_inbound.notify_project_id', ''));
        if ($projectUuid === '') {
            return null;
        }

        try {
            $project = Project::query()->where('uuid', $projectUuid)->first();
            if ($project === null) {
                Log::warning('Projeto configurado para aviso de lead inbound não encontrado.', [
                    'lead_uuid' => $lead->uuid,
                    'notify_project_id' => $projectUuid,
                ]);

                return null;
            }

            $column = $this->resolveOpenColumn();
            if ($column === null) {
                Log::warning('Nenhuma coluna aberta encontrada para criar card de aviso de lead inbound.', [
                    'lead_uuid' => $lead->uuid,
                    'project_uuid' => $project->uuid,
                ]);

                return null;
            }

            $assignee = $this->resolveAssignee($lead);

            $lastPos = (int) Task::query()
                ->withTrashed()
                ->where('board_column_id', $column->getKey())
                ->max('position');

            $task = new Task([
                'title' => $this->buildTitle($lead),
                'description' => $this->buildDescription($lead),
                'priority' => TaskPriority::HIGH,
                'visibility' => Visibility::INTERNAL,
            ]);

            $task->project()->associate($project);
            $task->board_column_id = $column->getKey();
            $task->position = $lastPos + 1;

            if ($assignee !== null) {
                $task->assignee()->associate($assignee);
                $task->creator()->associate($assignee);
            }

            $task->save();

            return $task;
        } catch (Throwable $e) {
            Log::warning('Falha ao criar card de aviso para lead inbound.', [
                'lead_uuid' => $lead->uuid,
                'notify_project_id' => $projectUuid,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function resolveOpenColumn(): ?BoardColumn
    {
        return BoardColumn::query()
            ->where('kind', ColumnKind::OPEN->value)
            ->orderBy('position')
            ->orderBy('id')
            ->first()
            ?? BoardColumn::query()
                ->whereNotIn('kind', ColumnKind::closedValues())
                ->orderBy('position')
                ->first();
    }

    private function resolveAssignee(CrmLead $lead): ?User
    {
        $assigneeUuid = trim((string) config('services.crm_inbound.notify_assignee_id', ''));
        if ($assigneeUuid === '') {
            return null;
        }

        $assignee = User::query()->where('uuid', $assigneeUuid)->first();
        if ($assignee === null) {
            Log::warning('Responsável configurado para aviso de lead inbound não encontrado.', [
                'lead_uuid' => $lead->uuid,
                'notify_assignee_id' => $assigneeUuid,
            ]);
        }

        return $assignee;
    }

    private function buildTitle(CrmLead $lead): string
    {
        $name = trim((string) $lead->name);
        $company = trim((string) ($lead->company_name ?? ''));

        if ($name === '') {
            $name = $company !== ''
                ? $company
                : trim((string) ($lead->email ?: $lead->phone ?: $lead->external_ref ?: 'Novo lead'));
        }

        $hasDistinctCompany = $company !== '' && mb_strtolower($company) !== mb_strtolower($name);
        $title = $hasDistinctCompany
            ? "[Lead] {$name} ({$company})"
            : "[Lead] {$name}";

        return Str::limit($title, 160, '');
    }

    private function buildDescription(CrmLead $lead): string
    {
        $frontendUrl = rtrim((string) config('notifications.frontend_url', config('app.url', 'http://localhost')), '/');
        $leadUrl = "{$frontendUrl}/crm?lead={$lead->uuid}";

        $lines = [
            '**Novo lead inbound recebido**',
            "- **Nome:** {$lead->name}",
        ];

        if (filled($lead->company_name)) {
            $lines[] = "- **Empresa:** {$lead->company_name}";
        }

        if (filled($lead->email)) {
            $lines[] = "- **E-mail:** {$lead->email}";
        }

        if (filled($lead->phone)) {
            $lines[] = "- **Telefone:** {$lead->phone}";
        }

        if (filled($lead->source)) {
            $lines[] = "- **Origem:** {$lead->source}";
        }

        $lines[] = "- **Lead no CRM:** {$leadUrl}";

        if (filled($lead->notes)) {
            $lines[] = '';
            $lines[] = '**Notas / Mensagem:**';
            $lines[] = (string) $lead->notes;
        }

        return implode("\n", $lines);
    }
}
