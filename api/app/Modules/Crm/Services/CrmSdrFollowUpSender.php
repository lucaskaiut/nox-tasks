<?php

namespace App\Modules\Crm\Services;

use App\Modules\Ai\Enums\AiError;
use App\Modules\Ai\Exceptions\AiGatewayException;
use App\Modules\Ai\Services\AiChannelService;
use App\Modules\Crm\Client\FalowClient;
use App\Modules\Crm\Enums\CrmActivityType;
use App\Modules\Crm\Enums\CrmMessageAuthor;
use App\Modules\Crm\Enums\CrmMessageStatus;
use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Enums\SdrAction;
use App\Modules\Crm\Enums\SdrFollowUpKind;
use App\Modules\Crm\Enums\SdrState;
use App\Modules\Crm\Jobs\SendSdrFollowUp;
use App\Modules\Crm\Models\CrmFollowUp;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Crm\Models\CrmSdrConversation;
use App\Modules\Crm\Models\CrmSdrSetting;
use App\Modules\Crm\Models\CrmWhatsAppMessage;
use App\Modules\Crm\Models\CrmWhatsAppSetting;
use App\Modules\Crm\Support\BusinessTime;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Envia os follow-ups do SDR na hora marcada. Dentro de 24 horas da última mensagem do lead, a IA escreve;
 * depois, só um modelo aprovado pela Meta. O que não puder sair vai para uma pessoa com o texto pronto.
 */
class CrmSdrFollowUpSender
{
    /** Conversa em andamento: a mensagem combinada espera uma pausa. */
    private const TALKING_MINUTES = 20;

    public function __construct(
        private readonly CrmSdrService $sdr,
        private readonly CrmSdrFollowUpPlanner $planner,
        private readonly CrmSdrPrompt $prompt,
        private readonly AiChannelService $ai,
        private readonly FalowClient $falow,
    ) {}

    public function dispatchDue(): int
    {
        return CrmFollowUp::query()->whereIn('kind', SdrFollowUpKind::sendable())->whereNull(['completed_at', 'sending_at'])
            ->where('due_at', '<=', now())->whereHas('lead')->orderBy('due_at')->limit(100)->pluck('id')
            ->each(fn (int $id) => SendSdrFollowUp::dispatch($id))->count();
    }

    public function send(CrmFollowUp $followUp): void
    {
        // A mesma trava das respostas: o lead pode estar escrevendo agora.
        $lock = Cache::lock("crm-sdr:{$followUp->lead_id}", 150);
        if (! $lock->get()) {
            return;
        }

        try {
            $followUp->refresh();
            $kind = $followUp->kind;
            if ($followUp->completed_at === null && $followUp->sending_at === null && $followUp->due_at->lte(now()) && in_array($kind, SdrFollowUpKind::sendable(), true)) {
                $this->sendLocked($followUp, $kind);
            }
        } finally {
            $lock->release();
        }
    }

    private function sendLocked(CrmFollowUp $followUp, SdrFollowUpKind $kind): void
    {
        $lead = $followUp->lead;
        $settings = $this->sdr->settings();
        $agreed = $kind === SdrFollowUpKind::AGREED;
        $on = $settings->enabled && $settings->follow_ups;

        if ($lead->status !== CrmStageOutcome::OPEN || $this->sdr->optedOut($lead) || (! $agreed && (! $on || $this->moved($followUp)))) {
            $followUp->delete();

            return;
        }

        $subject = $this->subject($settings);
        $manual = match (true) {
            ! $on => 'O SDR está desligado.',
            $agreed && $this->moved($followUp) => 'Uma pessoa está cuidando desta conversa.',
            $settings->mode !== CrmSdrSetting::AUTO => 'O SDR está no modo com aprovação.',
            default => null,
        };
        if ($manual !== null) {
            $this->planner->handToPerson($followUp, $manual, $kind->templateText($subject));

            return;
        }

        $lastMessage = $lead->whatsappMessages()->max('occurred_at');
        $wait = match (true) {
            ! BusinessTime::isOpen(now()) => now(),
            $this->sdr->sentSince() >= $settings->max_replies_per_day => now()->addDay(),
            $agreed && $lastMessage !== null && now()->subMinutes(self::TALKING_MINUTES)->lt($lastMessage) => now()->addMinutes(self::TALKING_MINUTES),
            default => null,
        };
        if ($wait !== null) {
            $followUp->update(['due_at' => BusinessTime::next($wait)]);

            return;
        }

        $lastFromLead = $lead->whatsappMessages()->where('author', CrmMessageAuthor::LEAD)->max('occurred_at');
        $inWindow = $lastFromLead !== null && now()->subMinutes(CrmSdrService::WINDOW_MINUTES)->lt($lastFromLead);

        if ($inWindow && $kind !== SdrFollowUpKind::THREE_DAYS && $kind !== SdrFollowUpKind::SEVEN_DAYS) {
            $this->write($followUp, $settings, $agreed);
        } elseif ($kind === SdrFollowUpKind::SAME_DAY) {
            $this->skip($followUp);
        } else {
            $this->sendTemplate($followUp, $kind, $subject);
        }
    }

    /** A IA escreve de acordo com a conversa. */
    private function write(CrmFollowUp $followUp, CrmSdrSetting $settings, bool $agreed): void
    {
        $lead = $followUp->lead;
        $conversation = CrmSdrConversation::query()->where('lead_id', $lead->id)->first();
        $history = $this->sdr->history($lead);

        try {
            if (! $this->ai->isUsable($settings->channel)) {
                throw new AiGatewayException(AiError::UNAVAILABLE);
            }
            $decision = $this->ai->generate(
                $settings->channel,
                $this->prompt->instructions($settings, $lead, $conversation)."\n\n".$this->prompt->followUp($agreed),
                $this->prompt->messages($history),
                $this->prompt->schema(),
                timeout: 45,
            )->data;
        } catch (AiGatewayException $e) {
            // Tenta de novo até acabarem as 24 horas; depois segue para o modelo.
            $e->error->isTemporary() ? $followUp->update(['due_at' => now()->addMinutes(10)]) : $this->giveUp($followUp, $agreed, $e->error->label());

            return;
        }

        $text = trim($decision['texto']);
        $action = SdrAction::from($decision['acao']);
        if ($action === SdrAction::REPLY && $text !== '') {
            $problem = $this->sdr->textProblem($settings, $history, $text);
            $problem === null ? $this->deliver($followUp, $text) : $this->giveUp($followUp, $agreed, $problem);

            return;
        }
        if ($agreed) {
            $this->planner->handToPerson($followUp, 'O SDR preferiu não escrever: '.trim($decision['motivo']), $text);
        } elseif ($action === SdrAction::HAND_OFF) {
            $followUp->delete();
            $this->sdr->handOff($lead, trim($decision['motivo']) ?: 'O SDR pediu ajuda.', null);
        } else {
            // A conversa não pede retomada.
            $followUp->delete();
        }
    }

    private function sendTemplate(CrmFollowUp $followUp, SdrFollowUpKind $kind, string $subject): void
    {
        $setting = CrmWhatsAppSetting::query()->first();
        $text = $kind->templateText($subject);

        try {
            $templates = $this->falow->templates((string) $setting?->falow_token, (string) $setting?->falow_account_id);
        } catch (Throwable $e) {
            report($e);
            $e instanceof RequestException && $e->response->clientError()
                ? $this->planner->handToPerson($followUp, 'O Falow não deixou consultar os modelos de mensagem. Confira o token.', $text)
                : $followUp->update(['due_at' => now()->addMinutes(30)]);

            return;
        }

        $approved = collect($templates)->contains(fn (array $item): bool => ($item['name'] ?? null) === $kind->template() && strtoupper((string) ($item['status'] ?? '')) === 'APPROVED');
        if (! $approved) {
            $this->planner->handToPerson($followUp, 'O modelo de mensagem ainda não está aprovado na Meta.', $text);

            return;
        }

        $this->deliver($followUp, $text, $kind->template(), $subject);
    }

    private function deliver(CrmFollowUp $followUp, string $text, ?string $template = null, string $subject = ''): void
    {
        $setting = CrmWhatsAppSetting::query()->first();
        $lead = $followUp->lead;

        $message = DB::transaction(function () use ($followUp, $lead, $setting, $text, $template): ?CrmWhatsAppMessage {
            CrmSdrConversation::query()->where('lead_id', $lead->id)->lockForUpdate()->first();
            // Enquanto o texto era escrito, o lead pode ter respondido ou alguém pode ter assumido ou concluído.
            if ($this->moved($followUp) || CrmFollowUp::query()->whereKey($followUp->id)->whereNull(['completed_at', 'sending_at'])->update(['sending_at' => now()]) !== 1) {
                return null;
            }
            $last = $lead->whatsappMessages()->whereNotNull('contact_phone')->latest('occurred_at')->first();
            $message = CrmWhatsAppMessage::create([
                'lead_id' => $lead->id,
                'phone_number_id' => $setting?->phone_number_id ?? $last?->phone_number_id,
                'contact_phone' => $last?->contact_phone,
                'external_id' => "sdr-follow-up:{$followUp->uuid}",
                'author' => CrmMessageAuthor::SDR,
                'type' => $template === null ? 'text' : 'template',
                'body' => $text,
                'status' => CrmMessageStatus::PENDING,
                'occurred_at' => now(),
            ]);
            CrmFollowUp::query()->whereKey($followUp->id)->update(['message_id' => $message->id]);

            return $message;
        });
        if ($message === null) {
            return;
        }

        $to = $message->contact_phone ?: (string) preg_replace('/\D+/', '', (string) $lead->phone);
        try {
            $sent = $template === null
                ? $this->falow->send((string) $setting?->falow_token, (string) $setting?->falow_account_id, $to, $text)
                : $this->falow->sendTemplate((string) $setting?->falow_token, (string) $setting?->falow_account_id, $to, $template, $subject);
        } catch (Throwable $e) {
            report($e);
            $refused = $e instanceof RequestException && $e->response->clientError();
            if ($refused) {
                $message->update(['status' => CrmMessageStatus::FAILED, 'error' => "O Falow recusou o envio ({$e->response->status()})."]);
            }
            $followUp->refresh()->update(['completed_at' => now()]);
            // Sem confirmação, reenviar arriscaria duplicar.
            $this->sdr->handOff($lead, $refused ? $message->error : 'Não foi possível confirmar se a retomada saiu. Confira no WhatsApp antes de escrever.', null, failed: true);

            return;
        }

        $message->update(['falow_message_id' => (string) $sent['id'], 'external_id' => $sent['meta_message_id'] ?? (string) $sent['id']]);
        $followUp->refresh()->update(['completed_at' => now(), 'notes' => $text]);
        $lead->update(['last_activity_at' => now()]);
        CrmLeadActivity::create(['lead_id' => $lead->id, 'type' => CrmActivityType::FOLLOW_UP, 'body' => "O SDR enviou um follow-up: {$followUp->title}."]);
        if ($followUp->kind === SdrFollowUpKind::AGREED) {
            CrmSdrConversation::query()->where('lead_id', $lead->id)->where('state', SdrState::CLOSED)->update(['state' => SdrState::ACTIVE, 'reason' => null]);
        }
        $this->planner->advance($followUp);
    }

    /** Se a conversa mudou depois do agendamento. */
    private function moved(CrmFollowUp $followUp): bool
    {
        $state = CrmSdrConversation::query()->where('lead_id', $followUp->lead_id)->first()?->state;
        if ($followUp->kind === SdrFollowUpKind::AGREED) {
            return ! in_array($state, [SdrState::ACTIVE, SdrState::CLOSED], true);
        }

        return $state !== SdrState::ACTIVE
            || CrmWhatsAppMessage::query()->where('lead_id', $followUp->lead_id)->where('author', '!=', CrmMessageAuthor::SDR)
                ->where('type', '!=', 'reaction')->where('created_at', '>', $followUp->created_at)->exists();
    }

    private function giveUp(CrmFollowUp $followUp, bool $agreed, string $reason): void
    {
        $agreed ? $this->planner->handToPerson($followUp, $reason, SdrFollowUpKind::AGREED->templateText($this->subject($this->sdr->settings()))) : $this->skip($followUp);
    }

    private function skip(CrmFollowUp $followUp): void
    {
        $this->planner->advance($followUp);
        $followUp->delete();
    }

    /** Com mais de uma oferta, não dá para saber de qual se falou. */
    private function subject(CrmSdrSetting $settings): string
    {
        $offers = $settings->offers ?? [];

        return count($offers) === 1 ? Str::limit(Str::squish(lcfirst((string) $offers[0]['name'])), 100, '') : 'a sua solicitação';
    }

    /** O que parou no meio ou não teve a entrega confirmada. */
    public function rescue(): int
    {
        $stuck = CrmFollowUp::query()->with('lead')->whereNotNull(['sending_at', 'message_id'])
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereNull('completed_at')->where('sending_at', '<', now()->subMinutes(5)))
                ->orWhere(fn ($q) => $q->where('sending_at', '<', now()->subMinutes(15))
                    ->whereIn('message_id', CrmWhatsAppMessage::query()->where('status', CrmMessageStatus::PENDING)->select('id'))))
            ->get();

        foreach ($stuck as $followUp) {
            // Sem a mensagem, o mesmo caso não avisa de novo.
            $followUp->update(['completed_at' => $followUp->completed_at ?? now(), 'message_id' => null]);
            if ($followUp->lead instanceof CrmLead) {
                $this->sdr->handOff($followUp->lead, 'A entrega da retomada não foi confirmada. Confira no WhatsApp antes de escrever.', null, failed: true);
            }
        }

        return $stuck->count();
    }
}
