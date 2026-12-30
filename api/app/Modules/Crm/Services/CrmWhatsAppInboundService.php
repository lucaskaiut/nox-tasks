<?php

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Enums\CrmActivityType;
use App\Modules\Crm\Enums\CrmMessageAuthor;
use App\Modules\Crm\Enums\CrmMessageStatus;
use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Crm\Models\CrmWhatsAppMessage;
use App\Modules\Crm\Models\CrmWhatsAppSetting;
use App\Modules\Crm\Support\BrazilianPhone;
use App\Modules\Tenant\Support\Facades\TenantContext;
use App\Modules\Workspace\Services\WhatsAppInboundTriageService as Falow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Conversas do número comercial: toda pessoa que escreve vira lead, e o que o time envia pelo aplicativo
 * marca o lead como contatado.
 */
class CrmWhatsAppInboundService
{
    /** Mensagens seguidas do lead dentro deste intervalo geram um aviso só. */
    private const NOTIFY_EVERY_MINUTES = 60;

    public function __construct(
        private readonly CrmProspectService $prospects,
        private readonly CrmWhatsAppNotifier $notifier,
        private readonly CrmSdrService $sdr,
    ) {}

    public function handles(?string $phoneNumberId): bool
    {
        return filled($phoneNumberId)
            && CrmWhatsAppSetting::query()->where('phone_number_id', $phoneNumberId)->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{idempotent: bool, action: string, lead: ?CrmLead, task: null, comment: null, attachment: null}
     */
    public function handleEvent(string $event, array $data): array
    {
        if ($event === Falow::EVENT_MESSAGE_STATUS) {
            $message = $this->find($data);
            if ($message === null) {
                return $this->result('status_unknown_message');
            }
            $this->advanceStatus($message, $data);

            return $this->result('status_updated', $message->lead);
        }

        $phone = Falow::normalizePhone((string) Arr::get($data, 'contact.phone', ''));
        if ($phone === '') {
            return $this->result('ignored_without_phone');
        }
        if ($this->occurredAt($data)->lt($this->setting($data)->active_since ?? now()->subDay())) {
            return $this->result('ignored_history');
        }

        // Duas mensagens simultâneas da mesma pessoa não podem criar dois leads.
        $key = BrazilianPhone::key($phone) ?? $phone;
        [$result, $notify] = Cache::lock('crm-whatsapp:'.TenantContext::tenantId().':'.$key, 30)
            ->block(10, fn (): array => DB::transaction(fn (): array => $this->store($event, $data, $phone)));

        $sdrAnswers = match ($result['action']) {
            'lead_message_stored' => $this->sdr->leadWrote($result['lead']),
            // A transcrição do áudio chegou depois.
            'message_completed' => $event !== Falow::EVENT_MESSAGE_ECHO && $this->sdr->leadWrote($result['lead']),
            default => false,
        };
        if ($notify && ! $sdrAnswers) {
            $this->notifier->send($result['lead'], 'crm_whatsapp_reply', 'WhatsApp', $this->text($data) ?? 'Enviou um arquivo ou áudio.');
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: bool}
     */
    private function store(string $event, array $data, string $phone): array
    {
        $existing = $this->find($data);
        if ($existing !== null) {
            $changes = array_filter([
                'body' => $existing->body ?? $this->text($data),
                'transcription' => $existing->transcription ?? $this->transcription($data),
            ], filled(...));
            $existing->fill($changes);
            $changed = $existing->isDirty();
            $existing->save();

            return [$this->result($changed ? 'message_completed' : 'duplicate_ignored', $existing->lead, ! $changed), false];
        }

        $fromLead = $event === Falow::EVENT_MESSAGE_RECEIVED
            || ($event === Falow::EVENT_MEDIA_READY && Arr::get($data, 'message.direction') !== 'outbound');
        $occurredAt = $this->occurredAt($data);
        $lead = $this->resolveLead($phone, Arr::get($data, 'contact.name'), $fromLead);
        $previous = $lead->whatsappMessages()->where('author', CrmMessageAuthor::LEAD)->latest('occurred_at')->first();
        $alreadyReplied = $lead->whatsappMessages()
            ->where('author', CrmMessageAuthor::LEAD)->where('occurred_at', '<=', $occurredAt)->exists();

        if (! $fromLead && $this->adoptSdrMessage($lead, $data)) {
            return [$this->result('message_completed', $lead), false];
        }

        CrmWhatsAppMessage::create([
            'lead_id' => $lead->id,
            'phone_number_id' => Arr::get($data, 'account.phone_number_id'),
            'contact_phone' => $phone,
            'external_id' => Arr::get($data, 'message.id'),
            'falow_message_id' => Arr::get($data, 'message.internal_id'),
            'author' => $fromLead ? CrmMessageAuthor::LEAD : CrmMessageAuthor::TEAM,
            'type' => Arr::get($data, 'message.type') ?: 'text',
            'body' => $this->text($data),
            'transcription' => $this->transcription($data),
            'status' => $fromLead ? null : (CrmMessageStatus::tryFrom((string) Arr::get($data, 'message.status')) ?? CrmMessageStatus::SENT),
            'occurred_at' => $occurredAt,
        ]);
        $lead->update(['last_activity_at' => now()]);

        if ($fromLead) {
            $this->moveToReplied($lead);
        } elseif (! $alreadyReplied) {
            // Quem escreveu primeiro foi o time: é o envio da lista de prospecção.
            $this->prospects->markSent($lead, null);
        } else {
            $this->sdr->teamWrote($lead);
        }

        $notify = $fromLead && ($previous === null || $previous->occurred_at->lt($occurredAt->subMinutes(self::NOTIFY_EVERY_MINUTES)));

        return [$this->result($fromLead ? 'lead_message_stored' : 'team_message_stored', $lead), $notify];
    }

    /**
     * Mensagem do SDR que saiu, mas cuja resposta do Falow se perdeu: não é uma pessoa escrevendo.
     *
     * @param  array<string, mixed>  $data
     */
    private function adoptSdrMessage(CrmLead $lead, array $data): bool
    {
        $message = $lead->whatsappMessages()->where('author', CrmMessageAuthor::SDR)->whereNull('falow_message_id')
            ->where('created_at', '>=', now()->subDay())->where('body', $this->text($data))->first();
        if ($message === null) {
            return false;
        }

        $message->update(['external_id' => Arr::get($data, 'message.id'), 'falow_message_id' => Arr::get($data, 'message.internal_id')]);
        $this->advanceStatus($message, $data);

        return true;
    }

    private function resolveLead(string $phone, ?string $contactName, bool $fromLead): CrmLead
    {
        $key = BrazilianPhone::key($phone);
        $lead = CrmLead::withTrashed()
            ->when($key !== null, fn ($q) => $q->where('phone_key', $key), fn ($q) => $q->where('phone', "+{$phone}"))
            ->orderByRaw('deleted_at is not null')
            ->orderByRaw('status in (?, ?)', [CrmStageOutcome::WON->value, CrmStageOutcome::LOST->value])
            ->orderByDesc('id')
            ->first();

        if ($lead?->trashed()) {
            $lead->restore();
            $this->log($lead, CrmActivityType::SYSTEM, 'Lead removido voltou ao CRM: houve conversa pelo WhatsApp comercial.');
        }
        if ($lead !== null) {
            return $lead;
        }

        $stage = CrmPipelineStage::query()->where('outcome', CrmStageOutcome::OPEN)->orderBy('position')->orderBy('id')->first();
        $lead = CrmLead::create([
            'name' => Str::limit(trim((string) $contactName) ?: "+{$phone}", 160, ''),
            'phone' => "+{$phone}",
            'source' => CrmLead::SOURCE_WHATSAPP_INBOUND,
            'stage_id' => $stage?->id,
            'status' => CrmStageOutcome::OPEN,
            'stage_changed_at' => $stage ? now() : null,
            'last_activity_at' => now(),
        ]);
        $this->log($lead, CrmActivityType::SYSTEM, $fromLead
            ? 'Lead criado: escreveu para o WhatsApp comercial.'
            : 'Lead criado: o time escreveu pelo WhatsApp comercial.');

        if ($key !== null && isset($this->prospects->clientPhoneKeys()[$key])) {
            $this->log($lead, CrmActivityType::SYSTEM, 'Este telefone já é de um cliente cadastrado.');
        }

        return $lead;
    }

    /** Só avança: quem já passou de "Respondeu", ganhou ou perdeu fica onde está. */
    private function moveToReplied(CrmLead $lead): void
    {
        $target = CrmPipelineStage::query()->where('name', 'Respondeu')->orderBy('position')->first();
        $current = $lead->stage;

        if ($target === null
            || in_array($lead->status, [CrmStageOutcome::WON, CrmStageOutcome::LOST], true)
            || ($current !== null && $current->position >= $target->position)) {
            return;
        }

        $lead->update(['stage_id' => $target->id, 'status' => $target->outcome, 'stage_changed_at' => now()]);
        $lead->setRelation('stage', $target);
        $this->log($lead, CrmActivityType::STAGE_CHANGED, sprintf('Respondeu no WhatsApp: etapa alterada de "%s" para "%s".', $current?->name ?? 'Sem etapa', $target->name), [
            'from_stage_id' => $current?->id,
            'to_stage_id' => $target->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function advanceStatus(CrmWhatsAppMessage $message, array $data): void
    {
        $next = CrmMessageStatus::tryFrom((string) Arr::get($data, 'message.status'));

        if ($next === null || $message->author === CrmMessageAuthor::LEAD || ! ($message->status?->canBecome($next) ?? true)) {
            return;
        }

        $error = Arr::get($data, 'message.error');
        $message->update([
            'status' => $next,
            'error' => $next === CrmMessageStatus::FAILED && filled($error)
                ? Str::limit(is_string($error) ? $error : (string) json_encode($error), 500, '')
                : null,
        ]);

        if ($next === CrmMessageStatus::FAILED && $message->author === CrmMessageAuthor::SDR) {
            $this->sdr->deliveryFailed($message);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function find(array $data): ?CrmWhatsAppMessage
    {
        $internalId = Arr::get($data, 'message.internal_id');

        return CrmWhatsAppMessage::query()
            ->where(fn ($q) => $q
                ->where('external_id', (string) Arr::get($data, 'message.id'))
                ->when(filled($internalId), fn ($q) => $q->orWhere('falow_message_id', (string) $internalId)))
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function setting(array $data): CrmWhatsAppSetting
    {
        return CrmWhatsAppSetting::query()->where('phone_number_id', Arr::get($data, 'account.phone_number_id'))->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function occurredAt(array $data): CarbonImmutable
    {
        $now = CarbonImmutable::now();

        try {
            $at = CarbonImmutable::parse((string) (Arr::get($data, 'message.timestamp') ?: $now->toIso8601String()))->utc();
        } catch (Throwable) {
            return $now;
        }

        return $at->min($now);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function text(array $data): ?string
    {
        return trim((string) Arr::get($data, 'message.text')) ?: null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function transcription(array $data): ?string
    {
        return trim((string) Arr::get($data, 'media.transcription')) ?: null;
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function log(CrmLead $lead, CrmActivityType $type, string $body, ?array $meta = null): void
    {
        CrmLeadActivity::create(['lead_id' => $lead->id, 'type' => $type, 'body' => $body, 'meta' => $meta]);
    }

    /**
     * @return array{idempotent: bool, action: string, lead: ?CrmLead, task: null, comment: null, attachment: null}
     */
    private function result(string $action, ?CrmLead $lead = null, bool $idempotent = false): array
    {
        return ['idempotent' => $idempotent, 'action' => $action, 'lead' => $lead, 'task' => null, 'comment' => null, 'attachment' => null];
    }
}
