<?php

namespace App\Modules\Integrations\Http\Controllers;

use App\Modules\Integrations\Models\PaperclipAgent;
use App\Modules\Integrations\Models\PaperclipRun;
use App\Modules\Shared\Http\Controllers\ApiController;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\User\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ingestão assinada (HMAC-SHA256) de atividade dos agentes do Paperclip.
 * Idempotente por paperclip_id (agentes) e id (execuções), preservando o histórico além de 48h.
 */
class PaperclipActivityController extends ApiController
{
    public function store(Request $request): JsonResponse
    {
        if (! $this->hasValidSignature($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Assinatura HMAC inválida ou ausente.',
            ], 401);
        }

        $data = $request->validate([
            'generated_at' => ['nullable', 'date'],
            'source' => ['nullable', 'string', 'max:64'],
            'agents' => ['nullable', 'array'],
            'agents.*.paperclip_id' => ['required', 'string', 'max:120'],
            'agents.*.name' => ['required', 'string', 'max:160'],
            'agents.*.role' => ['nullable', 'string', 'max:80'],
            'agents.*.title' => ['nullable', 'string', 'max:160'],
            'agents.*.status' => ['nullable', 'string', 'max:32'],
            'agents.*.reports_to' => ['nullable', 'string', 'max:120'],
            'agents.*.current_task' => ['nullable', 'array'],
            'agents.*.current_task.task_identifier' => ['nullable', 'string', 'max:80'],
            'agents.*.current_task.task_title' => ['nullable', 'string', 'max:500'],
            'agents.*.current_task.since' => ['nullable', 'string', 'max:64'],
            'runs' => ['nullable', 'array'],
            'runs.*.id' => ['required', 'string', 'max:120'],
            'runs.*.agent_id' => ['required', 'string', 'max:120'],
            'runs.*.status' => ['required', 'string', 'max:32'],
            'runs.*.source' => ['nullable', 'string', 'max:64'],
            'runs.*.created_at' => ['nullable', 'date'],
            'runs.*.started_at' => ['nullable', 'date'],
            'runs.*.finished_at' => ['nullable', 'date'],
            'runs.*.task_identifier' => ['nullable', 'string', 'max:80'],
            'runs.*.task_title' => ['nullable', 'string', 'max:500'],
            'runs.*.input_tokens' => ['nullable', 'integer', 'min:0'],
            'runs.*.output_tokens' => ['nullable', 'integer', 'min:0'],
            'runs.*.summary' => ['nullable', 'string', 'max:5000'],
        ]);

        $seenAt = isset($data['generated_at'])
            ? Carbon::parse($data['generated_at'])
            : now();

        $users = $this->loadCandidateUsers($request);

        $agentsCount = 0;
        $runsCount = 0;

        DB::transaction(function () use ($data, $seenAt, $users, &$agentsCount, &$runsCount): void {
            foreach ($data['agents'] ?? [] as $agentData) {
                $existing = PaperclipAgent::query()
                    ->where('paperclip_id', $agentData['paperclip_id'])
                    ->first();

                $userId = $existing?->user_id ?? $this->resolveUserId($agentData['name'], $users);

                PaperclipAgent::query()->updateOrCreate(
                    ['paperclip_id' => $agentData['paperclip_id']],
                    [
                        'name' => $agentData['name'],
                        'role' => $agentData['role'] ?? null,
                        'title' => $agentData['title'] ?? null,
                        'status' => $agentData['status'] ?? 'idle',
                        'reports_to' => $agentData['reports_to'] ?? null,
                        'current_task' => $agentData['current_task'] ?? null,
                        'user_id' => $userId,
                        'last_seen_at' => $seenAt,
                    ],
                );
                $agentsCount++;
            }

            foreach ($data['runs'] ?? [] as $runData) {
                PaperclipRun::query()->updateOrCreate(
                    ['id' => $runData['id']],
                    [
                        'agent_id' => $runData['agent_id'],
                        'status' => $runData['status'],
                        'source' => $runData['source'] ?? null,
                        'created_at_source' => isset($runData['created_at'])
                            ? Carbon::parse($runData['created_at'])
                            : null,
                        'started_at' => isset($runData['started_at'])
                            ? Carbon::parse($runData['started_at'])
                            : null,
                        'finished_at' => isset($runData['finished_at'])
                            ? Carbon::parse($runData['finished_at'])
                            : null,
                        'task_identifier' => $runData['task_identifier'] ?? null,
                        'task_title' => $runData['task_title'] ?? null,
                        'input_tokens' => (int) ($runData['input_tokens'] ?? 0),
                        'output_tokens' => (int) ($runData['output_tokens'] ?? 0),
                        'summary' => $runData['summary'] ?? null,
                    ],
                );
                $runsCount++;
            }
        });

        return $this->success([
            'agents_upserted' => $agentsCount,
            'runs_upserted' => $runsCount,
        ], 'Atividade sincronizada com sucesso.');
    }

    private function hasValidSignature(Request $request): bool
    {
        $secret = (string) config('services.paperclip.activity_hmac_secret', '');
        if ($secret === '') {
            return false;
        }

        $header = trim((string) $request->header('X-Nox-Signature', ''));
        if ($header === '') {
            return false;
        }

        $provided = str_starts_with($header, 'sha256=')
            ? substr($header, 7)
            : $header;

        if ($provided === '') {
            return false;
        }

        $expected = hash_hmac('sha256', (string) $request->getContent(), $secret);

        return hash_equals($expected, $provided);
    }

    /**
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function loadCandidateUsers(Request $request)
    {
        $tenantUuid = trim((string) ($request->header('X-Nox-Tenant')
            ?: config('services.paperclip.default_tenant_uuid', '')));

        $query = User::withoutTenancy()->whereNull('client_id');

        if ($tenantUuid !== '') {
            $tenant = Tenant::query()->where('uuid', $tenantUuid)->first();
            if ($tenant) {
                $query->where('tenant_id', $tenant->getKey());
            }
        }

        return $query->get(['id', 'name']);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, User>  $users
     */
    private function resolveUserId(string $agentName, $users): ?int
    {
        $normalizedAgent = Str::lower(Str::ascii(trim($agentName)));
        if ($normalizedAgent === '') {
            return null;
        }

        foreach ($users as $user) {
            $normalizedUser = Str::lower(Str::ascii(trim((string) $user->name)));
            if ($normalizedUser === $normalizedAgent) {
                return (int) $user->getKey();
            }
        }

        $firstToken = Str::before($normalizedAgent, ' ');
        if (strlen($firstToken) >= 3) {
            foreach ($users as $user) {
                $normalizedUser = Str::lower(Str::ascii(trim((string) $user->name)));
                $userFirstToken = Str::before($normalizedUser, ' ');
                if ($userFirstToken === $firstToken || str_starts_with($normalizedUser, $firstToken.' ')) {
                    return (int) $user->getKey();
                }
            }
        }

        return null;
    }
}
