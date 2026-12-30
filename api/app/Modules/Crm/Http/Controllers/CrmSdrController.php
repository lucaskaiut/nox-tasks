<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Ai\Models\AiChannel;
use App\Modules\Crm\Enums\SdrRunStatus;
use App\Modules\Crm\Enums\SdrState;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmSdrConversation;
use App\Modules\Crm\Models\CrmSdrRun;
use App\Modules\Crm\Models\CrmSdrSetting;
use App\Modules\Crm\Services\CrmSdrPrompt;
use App\Modules\Crm\Services\CrmSdrService;
use App\Modules\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CrmSdrController extends ApiController
{
    public function __construct(private readonly CrmSdrService $sdr) {}

    public function settings(): JsonResponse
    {
        return $this->success($this->presentSettings());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'mode' => ['required', Rule::in([CrmSdrSetting::DRAFT, CrmSdrSetting::AUTO])],
            'follow_ups' => ['sometimes', 'boolean'],
            'channel_id' => ['nullable', 'uuid', 'required_if:enabled,true'],
            'instructions' => ['nullable', 'string', 'max:12000'],
            'offers' => ['present', 'array', 'max:30'],
            'offers.*.name' => ['required', 'string', 'max:120'],
            'offers.*.price' => ['required', 'string', 'max:200'],
            'offers.*.details' => ['nullable', 'string', 'max:2000'],
            'max_replies_per_lead' => ['required', 'integer', 'between:1,100'],
            'max_replies_per_day' => ['required', 'integer', 'between:1,1000'],
        ], ['channel_id.required_if' => 'Escolha um canal de IA para ligar o SDR.']);

        $channelId = null;
        if (filled($data['channel_id'] ?? null)) {
            $channelId = AiChannel::query()->where('uuid', $data['channel_id'])->value('id')
                ?? throw ValidationException::withMessages(['channel_id' => ['Canal não encontrado.']]);
        }
        unset($data['channel_id']);

        CrmSdrSetting::query()->firstOrNew()->fill([
            ...$data,
            'offers' => array_map(fn (array $offer): array => [
                'name' => $offer['name'], 'price' => $offer['price'], 'details' => $offer['details'] ?? null,
            ], array_values($data['offers'])),
            'ai_channel_id' => $channelId,
        ])->save();

        return $this->success($this->presentSettings(), 'SDR salvo.');
    }

    /** Conversas esperando uma pessoa: respostas para aprovar e passagens. */
    public function queue(): JsonResponse
    {
        $drafts = CrmSdrRun::query()->with('lead')->whereHas('lead')->where('status', SdrRunStatus::DRAFT)->oldest()->limit(50)->get()
            ->map(fn (CrmSdrRun $run): array => $this->queueItem($run->lead, 'draft', $run->text, $run->created_at->toIso8601String()));
        $handed = CrmSdrConversation::query()->with('lead')->whereHas('lead')->where('state', SdrState::HANDED_OFF)->oldest('updated_at')->limit(50)->get()
            ->map(fn (CrmSdrConversation $item): array => $this->queueItem($item->lead, 'handed_off', $item->reason, $item->updated_at->toIso8601String()));

        return $this->success([...$drafts, ...$handed]);
    }

    public function show(CrmLead $lead): JsonResponse
    {
        return $this->success($this->sdr->present($lead));
    }

    public function pause(Request $request, CrmLead $lead): JsonResponse
    {
        $this->sdr->pause($lead, $request->user() ?? abort(403));

        return $this->success($this->sdr->present($lead), 'SDR pausado nesta conversa.');
    }

    public function resume(CrmLead $lead): JsonResponse
    {
        $this->sdr->resume($lead);

        return $this->success($this->sdr->present($lead), 'SDR ativo nesta conversa.');
    }

    public function approve(Request $request, CrmSdrRun $run): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:4000']]);
        $this->sdr->approve($run, $data['text'], $request->user() ?? abort(403));

        return $this->success($this->sdr->present($run->lead), 'Resposta enviada.');
    }

    public function discard(Request $request, CrmSdrRun $run): JsonResponse
    {
        $this->sdr->discard($run, $request->user() ?? abort(403));

        return $this->success($this->sdr->present($run->lead), 'Resposta descartada.');
    }

    /**
     * @return array<string, mixed>
     */
    private function presentSettings(): array
    {
        $settings = $this->sdr->settings();

        return [
            'enabled' => $settings->enabled,
            'mode' => $settings->mode,
            'follow_ups' => $settings->follow_ups,
            'channel_id' => $settings->channel?->uuid,
            'instructions' => $settings->instructions ?? CrmSdrPrompt::DEFAULT_INSTRUCTIONS,
            'offers' => $settings->offers ?? [],
            'max_replies_per_lead' => $settings->max_replies_per_lead,
            'max_replies_per_day' => $settings->max_replies_per_day,
            'channels' => AiChannel::query()->orderBy('name')->get()
                ->map(fn (AiChannel $channel): array => ['id' => $channel->uuid, 'name' => $channel->name, 'is_active' => $channel->is_active]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function queueItem(CrmLead $lead, string $kind, ?string $text, string $since): array
    {
        return ['lead_id' => $lead->uuid, 'lead_name' => $lead->company_name ?: $lead->name, 'kind' => $kind, 'text' => $text, 'since' => $since];
    }
}
