<?php

namespace App\Modules\OwnerPanel\Services;

use App\Modules\Crm\Enums\CrmActivityType;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Crm\Services\CrmFunnelReportService;
use App\Modules\Finance\Enums\TransactionStatus;
use App\Modules\Finance\Enums\TransactionType;
use App\Modules\Finance\Models\FinanceTransaction;
use App\Modules\Finance\Services\FinanceReportService;
use App\Modules\Integrations\Models\PaperclipAgent;
use App\Modules\Integrations\Models\PaperclipRun;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Enums\ColumnKind;
use App\Modules\Workspace\Enums\TaskPriority;
use App\Modules\Workspace\Models\Project;
use App\Modules\Workspace\Models\Task;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class OwnerPanelService
{
    public function __construct(
        private readonly FinanceReportService $financeReports,
        private readonly CrmFunnelReportService $crmReports,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $viewer, string $period = '7d'): array
    {
        $period = in_array($period, ['today', '7d', '30d'], true) ? $period : '7d';
        $since = match ($period) {
            'today' => Carbon::now()->startOfDay(),
            '30d' => Carbon::now()->subDays(30)->startOfDay(),
            default => Carbon::now()->subDays(7)->startOfDay(),
        };

        return [
            'period' => $period,
            'generated_at' => now()->toIso8601String(),
            'company' => [
                'needs_attention' => $this->buildNeedsAttention($viewer),
                'cash' => $this->buildCash(),
                'commercial' => $this->buildCommercial(),
                'clients' => $this->buildClients(),
                'deliveries' => $this->buildDeliveries(),
            ],
            'team' => $this->buildTeam($since),
            'recent_activity' => $this->buildRecentActivity($since),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildNeedsAttention(User $viewer): array
    {
        $today = Carbon::today()->toDateString();

        $tasks = Task::query()
            ->with(['column', 'project'])
            ->where('assignee_id', $viewer->getKey())
            ->whereHas('column', fn ($q) => $q->whereIn('kind', ColumnKind::openValues()))
            ->get();

        $priorityOrder = [
            TaskPriority::URGENT->value => 0,
            TaskPriority::HIGH->value => 1,
            TaskPriority::NORMAL->value => 2,
            TaskPriority::LOW->value => 3,
        ];

        return $tasks
            ->sort(function (Task $a, Task $b) use ($priorityOrder): int {
                $pa = $priorityOrder[$a->priority instanceof TaskPriority ? $a->priority->value : (string) $a->priority] ?? 9;
                $pb = $priorityOrder[$b->priority instanceof TaskPriority ? $b->priority->value : (string) $b->priority] ?? 9;
                if ($pa !== $pb) {
                    return $pa <=> $pb;
                }

                $da = $a->due_at?->toDateString() ?? '9999-12-31';
                $db = $b->due_at?->toDateString() ?? '9999-12-31';
                if ($da !== $db) {
                    return $da <=> $db;
                }

                return $a->id <=> $b->id;
            })
            ->take(20)
            ->map(function (Task $task) use ($today): array {
                $dueDate = $task->due_at?->toDateString();

                return [
                    'id' => $task->uuid,
                    'title' => $task->title,
                    'priority' => $task->priority instanceof TaskPriority ? $task->priority->value : (string) $task->priority,
                    'due_at' => $dueDate,
                    'is_overdue' => $dueDate !== null && $dueDate < $today,
                    'status' => [
                        'name' => $task->column?->name ?? 'Em aberto',
                        'kind' => $task->column?->kind instanceof ColumnKind ? $task->column->kind->value : (string) ($task->column?->kind ?? 'open'),
                        'color' => $task->column?->color ?? '#71717a',
                    ],
                    'project' => $task->project ? [
                        'id' => $task->project->uuid,
                        'name' => $task->project->name,
                    ] : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCash(): array
    {
        $monthStart = Carbon::today()->startOfMonth()->toDateString();
        $monthEnd = Carbon::today()->endOfMonth()->toDateString();
        $today = Carbon::today()->toDateString();
        $next30d = Carbon::today()->addDays(30)->toDateString();

        $cashFlow = $this->financeReports->cashFlow($monthStart, $monthEnd);
        $mrr = $this->financeReports->mrr();

        $receivableNext30d = (float) FinanceTransaction::query()
            ->where('type', TransactionType::INCOME->value)
            ->where('status', TransactionStatus::PENDING->value)
            ->whereDate('due_date', '>=', $today)
            ->whereDate('due_date', '<=', $next30d)
            ->sum('amount');

        return [
            'consolidated_balance' => round((float) ($cashFlow['consolidated_balance'] ?? 0), 2),
            'accounts' => $cashFlow['accounts'] ?? [],
            'received_this_month' => round((float) ($cashFlow['realized']['income'] ?? 0), 2),
            'receivable_next_30d' => round($receivableNext30d, 2),
            'overdue_receivable' => round((float) ($cashFlow['overdue']['receivable'] ?? 0), 2),
            'overdue_receivable_count' => (int) ($cashFlow['overdue']['receivable_count'] ?? 0),
            'overdue_payable' => round((float) ($cashFlow['overdue']['payable'] ?? 0), 2),
            'overdue_payable_count' => (int) ($cashFlow['overdue']['payable_count'] ?? 0),
            'mrr' => round((float) ($mrr['mrr'] ?? 0), 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCommercial(): array
    {
        $funnel = $this->crmReports->generate();
        $weekAgo = Carbon::now()->subDays(7);

        $newThisWeek = CrmLead::query()
            ->where('created_at', '>=', $weekAgo)
            ->count();

        $responsesThisWeek = CrmLeadActivity::query()
            ->where('created_at', '>=', $weekAgo)
            ->where('type', '!=', CrmActivityType::SYSTEM->value)
            ->count();

        return [
            'summary' => $funnel['summary'],
            'new_this_week' => $newThisWeek,
            'responses_this_week' => $responsesThisWeek,
            'stages' => $funnel['stages'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildClients(): array
    {
        $today = Carbon::today()->toDateString();
        $weekAgo = Carbon::now()->subDays(7);

        $projects = Project::query()
            ->with('client')
            ->whereNull('archived_at')
            ->orderBy('name')
            ->get();

        if ($projects->isEmpty()) {
            return [];
        }

        $tasks = Task::query()
            ->with('column')
            ->whereIn('project_id', $projects->pluck('id'))
            ->get(['id', 'project_id', 'board_column_id', 'due_at', 'completed_at']);

        $byProject = $tasks->groupBy('project_id');

        return $projects->map(function (Project $project) use ($byProject, $today, $weekAgo): array {
            /** @var Collection<int, Task> $projectTasks */
            $projectTasks = $byProject->get($project->getKey(), collect());

            $openCount = 0;
            $overdueCount = 0;
            $completedThisWeek = 0;

            foreach ($projectTasks as $task) {
                $kind = $task->column?->kind instanceof ColumnKind
                    ? $task->column->kind->value
                    : (string) ($task->column?->kind ?? 'open');

                if (in_array($kind, ColumnKind::openValues(), true)) {
                    $openCount++;
                    if ($task->due_at !== null && $task->due_at->toDateString() < $today) {
                        $overdueCount++;
                    }
                } elseif ($kind === ColumnKind::DONE->value && $task->completed_at !== null && $task->completed_at->gte($weekAgo)) {
                    $completedThisWeek++;
                }
            }

            return [
                'id' => $project->uuid,
                'name' => $project->name,
                'client_name' => $project->client?->name,
                'open_count' => $openCount,
                'overdue_count' => $overdueCount,
                'completed_this_week_count' => $completedThisWeek,
            ];
        })->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildDeliveries(): array
    {
        $weekAgo = Carbon::now()->subDays(7);

        $completedTasks = Task::query()
            ->with(['assignee', 'project'])
            ->whereNotNull('completed_at')
            ->where('completed_at', '>=', $weekAgo)
            ->orderByDesc('completed_at')
            ->get();

        return $completedTasks
            ->groupBy(fn (Task $task) => $task->assignee_id ?? 0)
            ->map(function (Collection $group): array {
                /** @var Task $first */
                $first = $group->first();
                $assignee = $first->assignee;

                return [
                    'assignee_id' => $assignee?->uuid,
                    'assignee_name' => $assignee?->name ?? 'Sem responsável',
                    'count' => $group->count(),
                    'tasks' => $group->take(10)->map(fn (Task $task): array => [
                        'id' => $task->uuid,
                        'title' => $task->title,
                        'project_name' => $task->project?->name,
                        'completed_at' => $task->completed_at?->toIso8601String(),
                    ])->values()->all(),
                ];
            })
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildTeam(Carbon $since): array
    {
        $agents = PaperclipAgent::query()
            ->with('user')
            ->orderBy('name')
            ->get();

        if ($agents->isEmpty()) {
            return [];
        }

        $ordered = $this->orderAgentsHierarchically($agents);

        $todayStart = Carbon::now()->startOfDay();
        $weekStart = Carbon::now()->subDays(7)->startOfDay();
        $runsSince = $since->lt($weekStart) ? $since : $weekStart;

        $runs = PaperclipRun::query()
            ->whereIn('agent_id', $agents->pluck('paperclip_id'))
            ->where(function ($q) use ($runsSince): void {
                $q->where('created_at_source', '>=', $runsSince)
                    ->orWhere(function ($q2) use ($runsSince): void {
                        $q2->whereNull('created_at_source')
                            ->where('created_at', '>=', $runsSince);
                    });
            })
            ->orderByDesc('created_at_source')
            ->orderByDesc('created_at')
            ->get()
            ->groupBy('agent_id');

        $userIds = $agents->pluck('user_id')->filter()->unique()->values()->all();
        $tasksByUser = $this->loadAgentTasksSummary($userIds, $since);

        return array_map(function (array $entry) use ($runs, $since, $todayStart, $weekStart, $tasksByUser): array {
            /** @var PaperclipAgent $agent */
            $agent = $entry['agent'];
            /** @var Collection<int, PaperclipRun> $agentRuns */
            $agentRuns = $runs->get($agent->paperclip_id, collect());

            $periodRuns = $agentRuns
                ->filter(fn (PaperclipRun $r) => ($r->created_at_source ?? $r->created_at)?->gte($since) ?? false)
                ->take(30)
                ->map(fn (PaperclipRun $r): array => [
                    'id' => $r->id,
                    'status' => $r->status,
                    'source' => $r->source,
                    'created_at' => ($r->created_at_source ?? $r->created_at)?->toIso8601String(),
                    'started_at' => $r->started_at?->toIso8601String(),
                    'finished_at' => $r->finished_at?->toIso8601String(),
                    'task_identifier' => $r->task_identifier,
                    'task_title' => $r->task_title,
                    'input_tokens' => $r->input_tokens,
                    'output_tokens' => $r->output_tokens,
                    'summary' => $r->summary,
                ])
                ->values()
                ->all();

            $todayRuns = $agentRuns->filter(fn (PaperclipRun $r) => ($r->created_at_source ?? $r->created_at)?->gte($todayStart) ?? false);
            $weekRuns = $agentRuns->filter(fn (PaperclipRun $r) => ($r->created_at_source ?? $r->created_at)?->gte($weekStart) ?? false);

            $usageToday = [
                'runs' => $todayRuns->count(),
                'input_tokens' => (int) $todayRuns->sum('input_tokens'),
                'output_tokens' => (int) $todayRuns->sum('output_tokens'),
                'total_tokens' => (int) $todayRuns->sum(fn (PaperclipRun $r) => $r->input_tokens + $r->output_tokens),
            ];

            $usageWeek = [
                'runs' => $weekRuns->count(),
                'input_tokens' => (int) $weekRuns->sum('input_tokens'),
                'output_tokens' => (int) $weekRuns->sum('output_tokens'),
                'total_tokens' => (int) $weekRuns->sum(fn (PaperclipRun $r) => $r->input_tokens + $r->output_tokens),
            ];

            $taskSummary = $agent->user_id !== null && isset($tasksByUser[$agent->user_id])
                ? $tasksByUser[$agent->user_id]
                : [
                    'created_count' => 0,
                    'completed_count' => 0,
                    'delegated_count' => 0,
                    'waiting_count' => 0,
                    'recent_links' => [],
                ];

            return [
                'paperclip_id' => $agent->paperclip_id,
                'name' => $agent->name,
                'role' => $agent->role,
                'title' => $agent->title,
                'status' => $agent->status,
                'reports_to' => $agent->reports_to,
                'level' => $entry['level'],
                'last_seen_at' => $agent->last_seen_at?->toIso8601String(),
                'current_task' => $agent->current_task,
                'next_cycle_hint' => $agent->status === 'idle' ? 'Aguardando próximo ciclo ou tarefa atribuída' : null,
                'user' => $agent->user ? [
                    'id' => $agent->user->uuid,
                    'name' => $agent->user->name,
                ] : null,
                'runs' => $periodRuns,
                'tasks' => $taskSummary,
                'usage' => [
                    'today' => $usageToday,
                    'week' => $usageWeek,
                ],
            ];
        }, $ordered);
    }

    /**
     * @param  Collection<int, PaperclipAgent>  $agents
     * @return list<array{agent: PaperclipAgent, level: int}>
     */
    private function orderAgentsHierarchically(Collection $agents): array
    {
        $byId = $agents->keyBy('paperclip_id');
        $childrenByParent = [];
        $roots = [];

        foreach ($agents as $agent) {
            $parentId = $agent->reports_to;
            if ($parentId === null || $parentId === '' || ! $byId->has($parentId) || $parentId === $agent->paperclip_id) {
                $roots[] = $agent;
            } else {
                $childrenByParent[$parentId][] = $agent;
            }
        }

        $ordered = [];
        $visited = [];

        $walk = function (PaperclipAgent $agent, int $level) use (&$walk, &$ordered, &$visited, $childrenByParent): void {
            if (isset($visited[$agent->paperclip_id])) {
                return;
            }
            $visited[$agent->paperclip_id] = true;
            $ordered[] = ['agent' => $agent, 'level' => $level];

            foreach ($childrenByParent[$agent->paperclip_id] ?? [] as $child) {
                $walk($child, $level + 1);
            }
        };

        foreach ($roots as $root) {
            $walk($root, 0);
        }

        // Caso exista algum ciclo de reports_to, garante que ninguém fica de fora.
        foreach ($agents as $agent) {
            if (! isset($visited[$agent->paperclip_id])) {
                $walk($agent, 0);
            }
        }

        return $ordered;
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, array<string, mixed>>
     */
    private function loadAgentTasksSummary(array $userIds, Carbon $since): array
    {
        if ($userIds === []) {
            return [];
        }

        $tasks = Task::query()
            ->with('column')
            ->where(function ($q) use ($userIds): void {
                $q->whereIn('created_by', $userIds)
                    ->orWhereIn('assignee_id', $userIds);
            })
            ->orderByDesc('updated_at')
            ->get();

        $result = [];
        foreach ($userIds as $uid) {
            $created = $tasks->filter(fn (Task $t) => $t->created_by === $uid && $t->created_at?->gte($since));
            $completed = $tasks->filter(fn (Task $t) => $t->assignee_id === $uid && $t->completed_at !== null && $t->completed_at->gte($since));
            $delegated = $tasks->filter(fn (Task $t) => $t->created_by === $uid && $t->assignee_id !== null && $t->assignee_id !== $uid && $t->created_at?->gte($since));
            $waiting = $tasks->filter(function (Task $t) use ($uid): bool {
                if ($t->assignee_id !== $uid) {
                    return false;
                }
                $kind = $t->column?->kind instanceof ColumnKind ? $t->column->kind->value : (string) ($t->column?->kind ?? '');

                return in_array($kind, [ColumnKind::WAITING->value, ColumnKind::PUBLISHING->value], true);
            });

            $links = collect()
                ->merge($waiting->map(fn (Task $t) => $this->formatTaskLink($t, 'waiting')))
                ->merge($delegated->map(fn (Task $t) => $this->formatTaskLink($t, 'delegated')))
                ->merge($completed->map(fn (Task $t) => $this->formatTaskLink($t, 'completed')))
                ->merge($created->map(fn (Task $t) => $this->formatTaskLink($t, 'created')))
                ->unique('id')
                ->take(10)
                ->values()
                ->all();

            $result[$uid] = [
                'created_count' => $created->count(),
                'completed_count' => $completed->count(),
                'delegated_count' => $delegated->count(),
                'waiting_count' => $waiting->count(),
                'recent_links' => $links,
            ];
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatTaskLink(Task $task, string $relation): array
    {
        return [
            'id' => $task->uuid,
            'title' => $task->title,
            'status_name' => $task->column?->name ?? 'Em aberto',
            'status_kind' => $task->column?->kind instanceof ColumnKind ? $task->column->kind->value : (string) ($task->column?->kind ?? 'open'),
            'relation' => $relation,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildRecentActivity(Carbon $since): array
    {
        $items = collect();

        $agentsById = PaperclipAgent::query()->pluck('name', 'paperclip_id');

        $runs = PaperclipRun::query()
            ->where(function ($q) use ($since): void {
                $q->where('created_at_source', '>=', $since)
                    ->orWhere(function ($q2) use ($since): void {
                        $q2->whereNull('created_at_source')
                            ->where('created_at', '>=', $since);
                    });
            })
            ->orderByDesc('created_at_source')
            ->orderByDesc('created_at')
            ->limit(25)
            ->get();

        foreach ($runs as $run) {
            $occurred = $run->finished_at ?? $run->started_at ?? $run->created_at_source ?? $run->created_at;
            $agentName = $agentsById[$run->agent_id] ?? $run->agent_id;
            $items->push([
                'id' => 'run:'.$run->id,
                'type' => 'agent_run',
                'occurred_at' => $occurred?->toIso8601String(),
                'title' => $run->task_title
                    ? trim(($run->task_identifier ? $run->task_identifier.' — ' : '').$run->task_title)
                    : 'Execução de agente ('.$run->status.')',
                'subtitle' => $run->summary ? mb_strimwidth($run->summary, 0, 180, '…') : null,
                'actor' => $agentName,
                'meta' => [
                    'status' => $run->status,
                    'tokens' => $run->input_tokens + $run->output_tokens,
                ],
                'link' => null,
            ]);
        }

        $tasks = Task::query()
            ->with(['creator', 'assignee', 'project'])
            ->where(function ($q) use ($since): void {
                $q->where('created_at', '>=', $since)
                    ->orWhere('completed_at', '>=', $since);
            })
            ->orderByDesc('updated_at')
            ->limit(25)
            ->get();

        foreach ($tasks as $task) {
            if ($task->completed_at !== null && $task->completed_at->gte($since)) {
                $items->push([
                    'id' => 'task_completed:'.$task->uuid,
                    'type' => 'task_completed',
                    'occurred_at' => $task->completed_at->toIso8601String(),
                    'title' => 'Card concluído: '.$task->title,
                    'subtitle' => $task->project?->name,
                    'actor' => $task->assignee?->name ?? $task->creator?->name,
                    'meta' => ['task_id' => $task->uuid],
                    'link' => '/w/tasks/'.$task->uuid,
                ]);
            } elseif ($task->created_at !== null && $task->created_at->gte($since)) {
                $items->push([
                    'id' => 'task_created:'.$task->uuid,
                    'type' => 'task_created',
                    'occurred_at' => $task->created_at->toIso8601String(),
                    'title' => 'Card criado: '.$task->title,
                    'subtitle' => $task->project?->name,
                    'actor' => $task->creator?->name,
                    'meta' => ['task_id' => $task->uuid],
                    'link' => '/w/tasks/'.$task->uuid,
                ]);
            }
        }

        $transactions = FinanceTransaction::query()
            ->with(['account', 'category'])
            ->where(function ($q) use ($since): void {
                $q->where('paid_at', '>=', $since->toDateString())
                    ->orWhere('created_at', '>=', $since);
            })
            ->orderByDesc('updated_at')
            ->limit(25)
            ->get();

        foreach ($transactions as $tx) {
            $occurred = $tx->paid_at ? Carbon::parse($tx->paid_at)->endOfDay() : $tx->created_at;
            $typeValue = $tx->type instanceof TransactionType ? $tx->type->value : (string) $tx->type;
            $statusValue = $tx->status instanceof TransactionStatus ? $tx->status->value : (string) $tx->status;

            $items->push([
                'id' => 'finance:'.$tx->uuid,
                'type' => 'finance_transaction',
                'occurred_at' => $occurred?->toIso8601String(),
                'title' => $tx->description,
                'subtitle' => trim(implode(' · ', array_filter([
                    $tx->account?->name,
                    $tx->category?->name,
                ]))),
                'actor' => null,
                'meta' => [
                    'transaction_type' => $typeValue,
                    'status' => $statusValue,
                    'amount' => round((float) $tx->amount, 2),
                ],
                'link' => '/finance/transactions',
            ]);
        }

        return $items
            ->sortByDesc('occurred_at')
            ->take(50)
            ->values()
            ->all();
    }
}
