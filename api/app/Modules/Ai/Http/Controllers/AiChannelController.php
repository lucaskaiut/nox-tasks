<?php

namespace App\Modules\Ai\Http\Controllers;

use App\Modules\Ai\Http\Resources\AiChannelResource;
use App\Modules\Ai\Models\AiChannel;
use App\Modules\Ai\Services\AiChannelService;
use App\Modules\Ai\Services\AiGatewayRegistry;
use App\Modules\Shared\Http\Controllers\ApiController;
use App\Modules\Tenant\Support\Facades\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AiChannelController extends ApiController
{
    public function __construct(
        private readonly AiGatewayRegistry $registry,
        private readonly AiChannelService $service,
    ) {}

    public function index(): JsonResponse
    {
        return $this->success(AiChannelResource::collection(AiChannel::query()->orderBy('name')->get()));
    }

    /** O que a tela precisa para montar o formulário de cada provedor. */
    public function drivers(): JsonResponse
    {
        return $this->success(collect($this->registry->availableTo(TenantContext::tenant()))
            ->map(fn (array $config, string $driver): array => [
                'driver' => $driver,
                'label' => $config['label'],
                'models' => $config['models'],
                'default_model' => $config['default_model'],
                'credential_label' => $config['credential_label'],
                'credential_hint' => $config['credential_hint'],
            ])->values());
    }

    public function store(Request $request): JsonResponse
    {
        $channel = $this->save(new AiChannel, $request);

        return $this->created(AiChannelResource::make($channel), 'Canal criado.');
    }

    public function update(Request $request, AiChannel $channel): JsonResponse
    {
        return $this->success(AiChannelResource::make($this->save($channel, $request)), 'Canal salvo.');
    }

    public function destroy(AiChannel $channel): JsonResponse
    {
        $channel->delete();

        return $this->success(null, 'Canal excluído.');
    }

    public function check(AiChannel $channel): JsonResponse
    {
        abort_unless(isset($this->registry->availableTo(TenantContext::tenant())[$channel->driver]), 403);
        $this->service->check($channel);

        return $this->success(AiChannelResource::make($channel));
    }

    private function save(AiChannel $channel, Request $request): AiChannel
    {
        $drivers = $this->registry->availableTo(TenantContext::tenant());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'driver' => ['required', 'string', Rule::in(array_keys($drivers))],
            'model' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9][A-Za-z0-9._:\/\-\[\]]*$/'],
            // Vazia mantém a atual. Nunca volta para a tela.
            'credential' => [$channel->exists && $request->input('driver') === $channel->driver ? 'nullable' : 'required', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
        ]);

        $credential = preg_replace('/\s+/', '', (string) ($data['credential'] ?? ''));
        unset($data['credential']);
        $channel->fill($data);

        if ($credential !== '') {
            $days = $drivers[$data['driver']]['credential_days'] ?? null;
            $channel->fill([
                'credential' => $credential,
                'credential_expires_at' => $days ? now()->addDays($days) : null,
                'credential_warned_days' => null,
                'credential_user_id' => $request->user()?->getKey(),
            ]);
        }
        if ($channel->isDirty(['credential', 'driver', 'model'])) {
            $channel->fill(['checked_at' => null, 'check_ok' => null, 'check_message' => null]);
        }
        $channel->save();

        return $channel;
    }
}
