<?php

namespace App\Modules\Crm\Services;

use App\Modules\Ai\Exceptions\AiGatewayException;
use App\Modules\Ai\Services\AiChannelService;
use App\Modules\Crm\Client\FalowClient;
use App\Modules\Crm\Enums\CrmActivityType;
use App\Modules\Crm\Enums\CrmMessageAuthor;
use App\Modules\Crm\Enums\CrmMessageStatus;
use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Enums\SdrAction;
use App\Modules\Crm\Enums\SdrRunStatus;
use App\Modules\Crm\Enums\SdrState;
use App\Modules\Crm\Jobs\AnswerLead;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Crm\Models\CrmSdrConversation;
use App\Modules\Crm\Models\CrmSdrRun;
use App\Modules\Crm\Models\CrmSdrSetting;
use App\Modules\Crm\Models\CrmWhatsAppMessage;
use App\Modules\Crm\Models\CrmWhatsAppSetting;
use App\Modules\Crm\Support\OptOut;
use App\Modules\Crm\Support\ReplyGuard;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * SDR do WhatsApp comercial. O modelo propõe; aqui se decide se pode responder, confere-se o texto e envia-se.
 * Toda parada vira aviso para uma pessoa: o lead nunca fica sem resposta em silêncio.
 */
class CrmSdrService
{
    /** Espera depois da última mensagem, para responder a várias de uma vez. */
    private const QUIET_SECONDS = 30;

    /** Janela de atendimento do WhatsApp, com folga para o envio. */
    public const WINDOW_MINUTES = 24 * 60 - 5;

    private const TRANSCRIPTION_MINUTES = 3;

    private const MAX_ATTEMPTS = 3;

    private const MAX_TEXT = 1200;

    private const HISTORY = 40;

    private const TEXT_TYPES = ['text', 'button', 'interactive', 'audio'];

    public function __construct(
        private readonly AiChannelService $ai,
        private readonly CrmSdrPrompt $prompt,
        private readonly CrmProspectService $prospects,
        private readonly CrmWhatsAppNotifier $notifier,
        private readonly FalowClient $falow,
        private readonly CrmSdrFollowUpPlanner $followUps,
    ) {}

    // --- Entradas vindas da conversa ---

    /** O lead escreveu. Devolve se o SDR cuida disso, para não haver dois avisos. */
    public function leadWrote(CrmLead $lead): bool
    {
        $this->followUps->cancel($lead);

        if (! $this->isOn($this->settings()) || ! $this->mayHandle($lead)) {
            return false;
        }

        AnswerLead::dispatch($lead->id)->delay(self::QUIET_SECONDS + 2)->afterCommit();

        return true;
    }

    /** Uma pessoa respondeu pelo aplicativo: o SDR sai da conversa até alguém retomar. */
    public function teamWrote(CrmLead $lead): void
    {
        $conversation = CrmSdrConversation::query()->where('lead_id', $lead->id)->first();
        if ($conversation?->state === SdrState::OPTED_OUT) {
            return;
        }

        $this->setState($lead, SdrState::PAUSED, 'Alguém da equipe respondeu pelo aplicativo.');
        $this->supersedeDrafts($lead);
    }

    public function deliveryFailed(CrmWhatsAppMessage $message): void
    {
        $run = CrmSdrRun::query()->where('message_id', $message->id)->first();
        $this->handOff($message->lead, 'A mensagem não foi entregue'.($message->error ? ": {$message->error}" : '.'), $run, SdrRunStatus::FAILED);
    }

    // --- Resposta ---

    public function answer(CrmLead $lead): void
    {
        $lock = Cache::lock("crm-sdr:{$lead->id}", 150);
        if (! $lock->get()) {
            AnswerLead::dispatch($lead->id)->delay(20);

            return;
        }

        try {
            $this->answerLocked($lead);
        } finally {
            $lock->release();
        }
    }

    private function answerLocked(CrmLead $lead): void
    {
        $settings = $this->settings();
        $pending = $this->pending($lead);
        $trigger = $pending->last();

        if (! $this->isOn($settings) || $trigger === null || ! $this->mayHandle($lead)) {
            return;
        }
        // Ainda chegando mensagem: a tarefa da última cuida de todas.
        if ($trigger->created_at->gt(now()->subSeconds(self::QUIET_SECONDS))) {
            return;
        }

        $conversation = $this->conversation($lead);
        if ($conversation->state === SdrState::CLOSED) {
            $conversation = $this->setState($lead, SdrState::ACTIVE);
        }

        $run = CrmSdrRun::query()->firstOrCreate(
            ['lead_id' => $lead->id, 'trigger_message_id' => $trigger->id, 'round' => $conversation->round],
            ['status' => SdrRunStatus::PROCESSING],
        );
        if ($run->status !== SdrRunStatus::PROCESSING) {
            return;
        }
        $this->supersedeDrafts($lead);

        if ($pending->contains(fn (CrmWhatsAppMessage $message): bool => OptOut::isAsked($message->text() ?? ''))) {
            $this->optOut($lead, $run);

            return;
        }

        $unread = $pending->first(fn (CrmWhatsAppMessage $message): bool => ! in_array($message->type, self::TEXT_TYPES, true) || blank($message->text()));
        if ($unread?->type === 'audio' && $unread->created_at->gt(now()->subMinutes(self::TRANSCRIPTION_MINUTES))) {
            AnswerLead::dispatch($lead->id)->delay(60);

            return;
        }

        $stop = match (true) {
            $conversation->wasRecentlyCreated && $this->isClient($lead) => 'Este telefone já é de um cliente.',
            $unread !== null => $unread->type === 'audio' ? 'Mandou um áudio sem transcrição.' : 'Mandou um arquivo ou uma mensagem que o SDR não lê.',
            $trigger->occurred_at->lt(now()->subMinutes(self::WINDOW_MINUTES)) => 'Passaram 24 horas da última mensagem do lead.',
            $this->sentSince($lead) >= $settings->max_replies_per_lead => 'O limite de respostas para este lead em 24 horas foi atingido.',
            $this->sentSince() >= $settings->max_replies_per_day => 'O limite diário de respostas do SDR foi atingido.',
            ! $this->ai->isUsable($settings->channel) => 'O canal de IA do SDR está desligado ou não foi escolhido.',
            default => null,
        };
        if ($stop !== null) {
            $this->handOff($lead, $stop, $run);

            return;
        }

        $this->decide($lead, $settings, $conversation, $run, $trigger);
    }

    private function decide(CrmLead $lead, CrmSdrSetting $settings, CrmSdrConversation $conversation, CrmSdrRun $run, CrmWhatsAppMessage $trigger): void
    {
        $history = $this->history($lead);
        $run->update(['attempts' => $run->attempts + 1]);

        try {
            $response = $this->ai->generate(
                $settings->channel,
                $this->prompt->instructions($settings, $lead, $conversation),
                $this->prompt->messages($history),
                $this->prompt->schema(),
                // Com o envio pelo Falow, cabe no tempo da tarefa na fila.
                timeout: 45,
            );
        } catch (AiGatewayException $e) {
            if ($e->error->isTemporary() && $run->attempts < self::MAX_ATTEMPTS) {
                AnswerLead::dispatch($lead->id)->delay(60 * $run->attempts);

                return;
            }
            $this->handOff($lead, $e->error->label(), $run, SdrRunStatus::FAILED);

            return;
        }

        $decision = $response->data;
        $action = SdrAction::from($decision['acao']);
        $text = trim($decision['texto']);
        $reason = Str::limit(trim($decision['motivo']), 490) ?: null;
        $run->update([
            'action' => $action,
            'text' => $text ?: null,
            'reason' => $reason,
            'closes' => $action === SdrAction::CLOSE,
            'call_back_at' => $this->callBackAt($decision['retomar_em']),
            'model' => $response->model,
            'input_tokens' => $response->inputTokens,
            'output_tokens' => $response->outputTokens,
        ]);

        // Enquanto o modelo pensava, o lead pode ter escrito ou alguém pode ter assumido.
        if ($this->sendBlock($run) !== null) {
            $run->update(['status' => SdrRunStatus::SUPERSEDED]);

            return;
        }
        $conversation->update(['summary' => Str::limit(trim($decision['resumo']), 1500) ?: $conversation->summary]);

        if ($decision['nao_contatar']) {
            $this->optOut($lead, $run);

            return;
        }
        if ($action === SdrAction::HAND_OFF || ($action === SdrAction::REPLY && $text === '')) {
            $this->handOff($lead, $reason ?? 'O SDR pediu ajuda.', $run);

            return;
        }
        if ($text === '' || $action === SdrAction::SKIP) {
            $run->update(['status' => SdrRunStatus::SKIPPED]);
            if ($action === SdrAction::CLOSE) {
                $this->setState($lead, SdrState::CLOSED, $reason);
            }
            $this->planFollowUp($run);

            return;
        }

        $warning = $this->textProblem($settings, $history, $text);

        if ($settings->mode !== CrmSdrSetting::AUTO) {
            $run->update(['status' => SdrRunStatus::DRAFT, 'warning' => $warning]);
            $this->notifier->send($lead, 'crm_sdr_draft', 'Resposta para aprovar', $text);

            return;
        }
        if ($warning !== null) {
            $run->update(['warning' => $warning]);
            $this->handOff($lead, $warning, $run);

            return;
        }

        $this->send($run);
    }

    // --- Envio ---

    /** @return ?string Por que não dá mais para enviar esta resposta. */
    private function sendBlock(CrmSdrRun $run, bool $approved = false): ?string
    {
        $trigger = $run->trigger;
        $state = CrmSdrConversation::query()->where('lead_id', $run->lead_id)->lockForUpdate()->first()?->state;
        $newest = $this->history($run->lead)->last();

        return match (true) {
            $state !== SdrState::ACTIVE => 'O SDR não está mais ativo nesta conversa.',
            // O botão geral para tudo, menos o que uma pessoa aprova.
            ! $approved && ! $this->isOn($this->settings()) => 'O SDR foi desligado.',
            $newest?->id !== $trigger->id => 'A conversa andou depois desta resposta.',
            $trigger->occurred_at->lt(now()->subMinutes(self::WINDOW_MINUTES)) => 'Passaram 24 horas da última mensagem do lead. Responda pelo aplicativo quando ele escrever.',
            default => null,
        };
    }

    /** @return ?string O que impediu o envio. */
    private function send(CrmSdrRun $run, ?User $approver = null): ?string
    {
        $setting = CrmWhatsAppSetting::query()->first();
        $lead = $run->lead;

        [$message, $block] = DB::transaction(function () use ($run, $approver, $lead): array {
            $block = $this->sendBlock($run, $approver !== null);
            $claimed = $block === null && CrmSdrRun::query()->whereKey($run->id)
                ->whereIn('status', [SdrRunStatus::PROCESSING, SdrRunStatus::DRAFT])
                ->update(['status' => SdrRunStatus::SENDING, 'decided_by' => $approver?->id]) === 1;
            if (! $claimed) {
                return [null, $block ?? 'Esta resposta já foi tratada.'];
            }

            $trigger = $run->trigger;
            $message = CrmWhatsAppMessage::create([
                'lead_id' => $lead->id,
                'phone_number_id' => $trigger->phone_number_id,
                'contact_phone' => $trigger->contact_phone,
                'external_id' => "sdr:{$run->uuid}",
                'author' => CrmMessageAuthor::SDR,
                'type' => 'text',
                'body' => $run->text,
                'status' => CrmMessageStatus::PENDING,
                'occurred_at' => now(),
            ]);
            CrmSdrRun::query()->whereKey($run->id)->update(['message_id' => $message->id]);

            return [$message, null];
        });
        if ($message === null) {
            CrmSdrRun::query()->whereKey($run->id)->whereIn('status', [SdrRunStatus::PROCESSING, SdrRunStatus::DRAFT])
                ->update(['status' => SdrRunStatus::SUPERSEDED]);

            return $block;
        }
        $run->refresh();

        try {
            $sent = $this->falow->send(
                (string) $setting?->falow_token,
                (string) $setting?->falow_account_id,
                $message->contact_phone ?: (string) preg_replace('/\D+/', '', (string) $lead->phone),
                $run->text,
            );
        } catch (Throwable $e) {
            $refused = $e instanceof RequestException && $e->response->clientError();
            report($e);
            if ($refused) {
                $message->update(['status' => CrmMessageStatus::FAILED, 'error' => "O Falow recusou o envio ({$e->response->status()})."]);
            }
            // Sem resposta do Falow, a mensagem pode ter saído: reenviar arriscaria duplicar.
            $reason = $refused ? $message->error : 'Não foi possível confirmar se a mensagem saiu. Confira no WhatsApp antes de responder.';
            $this->handOff($lead, $reason, $run, SdrRunStatus::FAILED);

            return $reason;
        }

        $message->update(['falow_message_id' => (string) $sent['id'], 'external_id' => $sent['meta_message_id'] ?? (string) $sent['id']]);
        $run->update(['status' => SdrRunStatus::SENT]);
        $lead->update(['last_activity_at' => now()]);
        if ($run->closes) {
            $this->setState($lead, SdrState::CLOSED, $run->reason);
        }
        $this->planFollowUp($run);

        return null;
    }

    /** @param  Collection<int, CrmWhatsAppMessage>  $history */
    public function textProblem(CrmSdrSetting $settings, Collection $history, string $text): ?string
    {
        return mb_strlen($text) > self::MAX_TEXT ? 'A resposta ficou longa demais.' : ReplyGuard::problem(
            $text,
            implode("\n", [$this->prompt->offers($settings), $settings->instructions, ...$this->texts($history, CrmMessageAuthor::TEAM)]),
            implode("\n", $this->texts($history, CrmMessageAuthor::LEAD)),
        );
    }

    /** Conversa encerrada só volta se o lead tiver dito quando. */
    private function planFollowUp(CrmSdrRun $run): void
    {
        if ($this->settings()->follow_ups && (! $run->closes || $run->call_back_at !== null)) {
            $this->followUps->plan($run->lead, $run->call_back_at);
        }
    }

    /** Data impossível ou já passada é ignorada. */
    private function callBackAt(string $value): ?CarbonImmutable
    {
        try {
            $at = filled($value) ? CarbonImmutable::parse($value, CrmFollowUpService::TIMEZONE)->utc() : null;
        } catch (Throwable) {
            return null;
        }

        return $at !== null && $at->isFuture() && $at->lt(now()->addYear()) ? $at : null;
    }

    // --- Ações de uma pessoa ---

    public function approve(CrmSdrRun $run, string $text, User $user): void
    {
        if ($run->status !== SdrRunStatus::DRAFT) {
            throw ValidationException::withMessages(['text' => ['Esta resposta já foi tratada.']]);
        }
        $run->update(['text' => trim($text)]);

        $problem = $this->send($run, $user);
        if ($problem !== null) {
            throw ValidationException::withMessages(['text' => [$problem]]);
        }
    }

    public function discard(CrmSdrRun $run, User $user): void
    {
        CrmSdrRun::query()->whereKey($run->id)->where('status', SdrRunStatus::DRAFT)
            ->update(['status' => SdrRunStatus::DISCARDED, 'decided_by' => $user->id]);
    }

    public function pause(CrmLead $lead, User $user): void
    {
        $this->ensureContactable($lead);
        $this->setState($lead, SdrState::PAUSED, "Pausado por {$user->name}.");
        $this->supersedeDrafts($lead);
    }

    public function resume(CrmLead $lead): void
    {
        $this->ensureContactable($lead);
        if ($lead->status !== CrmStageOutcome::OPEN) {
            throw ValidationException::withMessages(['lead' => ['Este lead já foi ganho ou perdido. Volte para uma etapa aberta para ativar o SDR.']]);
        }
        $conversation = $this->setState($lead, SdrState::ACTIVE);
        $conversation->increment('round');
        $this->supersedeDrafts($lead);

        if ($this->isOn($this->settings()) && $this->pending($lead)->last()?->occurred_at->gte(now()->subMinutes(self::WINDOW_MINUTES))) {
            AnswerLead::dispatch($lead->id)->delay(self::QUIET_SECONDS);
        }
    }

    private function ensureContactable(CrmLead $lead): void
    {
        if ($this->optedOut($lead)) {
            throw ValidationException::withMessages(['lead' => ['Esta pessoa pediu para não receber mais mensagens.']]);
        }
    }

    // --- Recuperação ---

    public function crashed(CrmLead $lead): void
    {
        $run = CrmSdrRun::query()->where('lead_id', $lead->id)->whereIn('status', [SdrRunStatus::PROCESSING, SdrRunStatus::SENDING])->latest('id')->first();
        if ($run !== null) {
            $this->handOff($lead, $this->crashReason($run), $run, SdrRunStatus::FAILED);
        }
    }

    /** O que parou no meio, por queda do servidor ou falta de confirmação, vira aviso. */
    public function rescue(): int
    {
        $stuck = CrmSdrRun::query()->with(['lead', 'message'])
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', SdrRunStatus::PROCESSING)->where('updated_at', '<', now()->subMinutes(10)))
                ->orWhere(fn ($q) => $q->where('status', SdrRunStatus::SENDING)->where('updated_at', '<', now()->subMinutes(5)))
                ->orWhere(fn ($q) => $q->where('status', SdrRunStatus::SENT)->where('updated_at', '<', now()->subMinutes(15))
                    ->whereHas('message', fn ($q) => $q->where('status', CrmMessageStatus::PENDING))))
            ->get();

        foreach ($stuck as $run) {
            $run->lead === null
                ? $run->update(['status' => SdrRunStatus::FAILED])
                : $this->handOff($run->lead, $this->crashReason($run), $run, SdrRunStatus::FAILED);
        }

        return $stuck->count();
    }

    private function crashReason(CrmSdrRun $run): string
    {
        return $run->status === SdrRunStatus::PROCESSING
            ? 'O SDR não conseguiu terminar a resposta.'
            : 'A entrega da mensagem não foi confirmada. Confira no WhatsApp antes de responder.';
    }

    // --- Situação ---

    /**
     * @return array<string, mixed>
     */
    public function present(CrmLead $lead): array
    {
        $conversation = CrmSdrConversation::query()->where('lead_id', $lead->id)->first();
        $draft = CrmSdrRun::query()->where('lead_id', $lead->id)->where('status', SdrRunStatus::DRAFT)->latest('id')->first();
        $handed = $conversation?->state === SdrState::HANDED_OFF
            ? CrmSdrRun::query()->where('lead_id', $lead->id)->whereIn('status', [SdrRunStatus::HANDED_OFF, SdrRunStatus::FAILED])->whereNull('message_id')->latest('id')->first()
            : null;
        $mayHandle = $this->mayHandle($lead);
        $state = match (true) {
            $this->optedOut($lead) => SdrState::OPTED_OUT,
            $conversation === null || $conversation->state === SdrState::ACTIVE => $mayHandle ? SdrState::ACTIVE : SdrState::PAUSED,
            default => $conversation->state,
        };

        return [
            'enabled' => $this->isOn($this->settings()),
            'state' => $state->value,
            'reason' => match (true) {
                $lead->status !== CrmStageOutcome::OPEN && $state !== SdrState::OPTED_OUT => 'O lead já foi ganho ou perdido.',
                $conversation === null && ! $mayHandle => 'O SDR só começa sozinho com leads até a etapa "Respondeu" que ninguém da equipe esteja atendendo.',
                default => $conversation?->reason,
            },
            'summary' => $conversation?->summary,
            'suggestion' => $handed?->text,
            'draft' => $draft === null ? null : [
                'id' => $draft->uuid,
                'text' => $draft->text,
                'reason' => $draft->reason,
                'warning' => $draft->warning,
                'closes' => $draft->closes,
                'created_at' => $draft->created_at->toIso8601String(),
            ],
        ];
    }

    public function settings(): CrmSdrSetting
    {
        return CrmSdrSetting::query()->with('channel.tenant')->first() ?? new CrmSdrSetting;
    }

    private function isOn(CrmSdrSetting $settings): bool
    {
        return $settings->enabled;
    }

    /** Se o SDR pode conduzir esta conversa agora. Não grava nada. */
    private function mayHandle(CrmLead $lead): bool
    {
        if ($lead->status !== CrmStageOutcome::OPEN || $this->optedOut($lead)) {
            return false;
        }

        $state = CrmSdrConversation::query()->where('lead_id', $lead->id)->first()?->state;
        if ($state !== null) {
            return in_array($state, [SdrState::ACTIVE, SdrState::CLOSED], true);
        }

        // Conversa nova: só até "Respondeu". Quem já está em proposta é da equipe, a menos que alguém ative.
        $limit = CrmPipelineStage::query()->where('name', 'Respondeu')->orderBy('position')->value('position');
        if ($limit !== null && ($lead->stage?->position ?? 0) > $limit) {
            return false;
        }

        $firstFromLead = $lead->whatsappMessages()->where('author', CrmMessageAuthor::LEAD)->min('occurred_at');

        return $firstFromLead === null
            || ! $lead->whatsappMessages()->where('author', CrmMessageAuthor::TEAM)->where('occurred_at', '>', $firstFromLead)->exists();
    }

    private function conversation(CrmLead $lead): CrmSdrConversation
    {
        return CrmSdrConversation::query()->firstOrCreate(['lead_id' => $lead->id], ['state' => SdrState::ACTIVE]);
    }

    private function setState(CrmLead $lead, SdrState $state, ?string $reason = null): CrmSdrConversation
    {
        if ($state !== SdrState::ACTIVE) {
            $this->followUps->cancel($lead);
        }

        return CrmSdrConversation::query()->updateOrCreate(['lead_id' => $lead->id], ['state' => $state, 'reason' => Str::limit((string) $reason, 490) ?: null]);
    }

    public function handOff(CrmLead $lead, string $reason, ?CrmSdrRun $run, SdrRunStatus $status = SdrRunStatus::HANDED_OFF, bool $failed = false): void
    {
        $status = $failed ? SdrRunStatus::FAILED : $status;
        $run?->update(['status' => $status, 'reason' => Str::limit($reason, 490)]);
        // Quem já assumiu ou encerrou não precisa de nova passagem, mas uma falha de entrega sempre avisa.
        $state = $this->conversation($lead)->state;
        if (in_array($state, [SdrState::ACTIVE, SdrState::CLOSED], true)) {
            $this->setState($lead, SdrState::HANDED_OFF, $reason);
        } elseif ($status !== SdrRunStatus::FAILED) {
            return;
        }

        $this->supersedeDrafts($lead);
        $this->log($lead, "SDR passou a conversa para a equipe: {$reason}");
        $this->notifier->send($lead, 'crm_sdr_handoff', 'O SDR precisa de você', $reason);
    }

    private function optOut(CrmLead $lead, CrmSdrRun $run): void
    {
        $run->update(['status' => SdrRunStatus::SKIPPED, 'action' => SdrAction::CLOSE, 'closes' => true]);
        $this->setState($lead, SdrState::OPTED_OUT, 'Pediu para não receber mais mensagens.');
        $this->supersedeDrafts($lead);
        $this->prospects->discard($lead, 'Pediu para não receber mais mensagens.', null);
        $this->notifier->send($lead, 'crm_sdr_opt_out', 'Pediu para não ser mais chamado', 'O lead foi para Perdido e o SDR não escreve mais para ele.');
    }

    /** O pedido vale para o telefone, mesmo que ele apareça em outro lead. */
    public function optedOut(CrmLead $lead): bool
    {
        return CrmSdrConversation::query()->where('state', SdrState::OPTED_OUT)
            ->whereIn('lead_id', CrmLead::withTrashed()
                ->where('id', $lead->id)
                ->when(filled($lead->phone_key), fn ($q) => $q->orWhere('phone_key', $lead->phone_key))
                ->select('id'))
            ->exists();
    }

    private function isClient(CrmLead $lead): bool
    {
        return $lead->isConverted() || (filled($lead->phone_key) && isset($this->prospects->clientPhoneKeys()[$lead->phone_key]));
    }

    private function supersedeDrafts(CrmLead $lead): void
    {
        CrmSdrRun::query()->where('lead_id', $lead->id)->where('status', SdrRunStatus::DRAFT)->update(['status' => SdrRunStatus::SUPERSEDED]);
    }

    /** Respostas do SDR nas últimas 24 horas. */
    public function sentSince(?CrmLead $lead = null): int
    {
        return CrmWhatsAppMessage::query()->where('author', CrmMessageAuthor::SDR)
            ->when($lead !== null, fn ($q) => $q->where('lead_id', $lead->id))
            ->where('created_at', '>=', now()->subDay())->count();
    }

    /**
     * Mensagens do lead ainda sem resposta. Reação não pede resposta.
     *
     * @return Collection<int, CrmWhatsAppMessage>
     */
    private function pending(CrmLead $lead): Collection
    {
        $history = $this->history($lead);
        $lastReply = $history->search(fn (CrmWhatsAppMessage $message): bool => $message->is($history->last(
            fn (CrmWhatsAppMessage $message): bool => $message->author !== CrmMessageAuthor::LEAD,
        )));

        return $history->slice($lastReply === false ? 0 : $lastReply + 1)->values();
    }

    /**
     * @return Collection<int, CrmWhatsAppMessage>
     */
    public function history(CrmLead $lead): Collection
    {
        return CrmWhatsAppMessage::query()->where('lead_id', $lead->id)->where('type', '!=', 'reaction')
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', CrmMessageStatus::FAILED))
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(self::HISTORY)->get()->reverse()->values();
    }

    /**
     * @param  Collection<int, CrmWhatsAppMessage>  $history
     * @return list<string>
     */
    private function texts(Collection $history, CrmMessageAuthor $author): array
    {
        return $history->where('author', $author)->map(fn (CrmWhatsAppMessage $message): string => $message->text() ?? '')->values()->all();
    }

    private function log(CrmLead $lead, string $body): void
    {
        CrmLeadActivity::create(['lead_id' => $lead->id, 'type' => CrmActivityType::SYSTEM, 'body' => $body]);
    }
}
