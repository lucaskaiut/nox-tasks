<?php

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Enums\CrmActivityType;
use App\Modules\Crm\Enums\CrmMessageAuthor;
use App\Modules\Crm\Enums\SdrFollowUpKind;
use App\Modules\Crm\Models\CrmFollowUp;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Crm\Models\CrmWhatsAppSetting;
use App\Modules\Crm\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/** Agenda e cancela os follow-ups do SDR. Há no máximo uma retomada pendente por lead. */
class CrmSdrFollowUpPlanner
{
    private const FIRST_HOURS = 4;

    private const DECISION_DAYS = 3;

    /** O SDR falou e agora espera o lead. */
    public function plan(CrmLead $lead, ?CarbonInterface $callBackAt = null): void
    {
        $this->cancel($lead);

        if ($callBackAt !== null) {
            $this->pending($lead)->where('kind', SdrFollowUpKind::AGREED)->delete();
            $followUp = $this->create($lead, SdrFollowUpKind::AGREED, BusinessTime::next($callBackAt), now());
            CrmLeadActivity::create([
                'lead_id' => $lead->id,
                'type' => CrmActivityType::FOLLOW_UP,
                'body' => 'O lead pediu para ser chamado em '.$followUp->due_at->setTimezone(CrmFollowUpService::TIMEZONE)->format('d/m/Y \à\s H:i').'. O SDR agendou.',
            ]);

            return;
        }

        $anchor = $lead->whatsappMessages()->where('author', CrmMessageAuthor::LEAD)->max('occurred_at');
        $hasDate = $this->pending($lead)->where('kind', SdrFollowUpKind::AGREED)->exists();
        if ($anchor === null || $hasDate || ! $lead->whatsappMessages()->where('author', CrmMessageAuthor::SDR)->exists()) {
            return;
        }

        $anchor = CarbonImmutable::parse($anchor, 'UTC');
        $first = BusinessTime::next(now()->addHours(self::FIRST_HOURS));
        // Na véspera de fim de semana, as 24 horas acabam antes do próximo horário comercial.
        $first->lt($anchor->addMinutes(CrmSdrService::WINDOW_MINUTES))
            ? $this->create($lead, SdrFollowUpKind::SAME_DAY, $first, $anchor)
            : $this->schedule($lead, SdrFollowUpKind::THREE_DAYS, $anchor);
    }

    /** A tentativa passou: agenda a próxima. */
    public function advance(CrmFollowUp $followUp): void
    {
        $next = $followUp->kind?->next();
        if ($next !== null) {
            $this->schedule($followUp->lead, $next, $followUp->kind === SdrFollowUpKind::AGREED ? now() : ($followUp->anchor_at ?? now()));
        }
    }

    /** O lead respondeu ou alguém assumiu. A data que o lead pediu continua valendo. */
    public function cancel(CrmLead $lead): void
    {
        $this->pending($lead)->whereIn('kind', SdrFollowUpKind::cadence())->delete();
    }

    /** O SDR não pode enviar: vira um follow-up comum, com aviso e texto pronto. */
    public function handToPerson(CrmFollowUp $followUp, string $reason, ?string $text): void
    {
        $followUp->update([
            'kind' => null,
            'title' => 'Enviar à mão: '.mb_strtolower($followUp->kind?->title() ?? 'retomada'),
            'notes' => $reason.($text ? "\n\n{$text}" : ''),
            'due_at' => now(),
            'notified_at' => null,
            'assigned_to' => $this->person($followUp->lead),
        ]);
    }

    private function schedule(CrmLead $lead, SdrFollowUpKind $kind, CarbonInterface $anchor): void
    {
        $at = match ($kind) {
            SdrFollowUpKind::THREE_DAYS => $anchor->toImmutable()->addDays(3),
            SdrFollowUpKind::SEVEN_DAYS => $anchor->toImmutable()->addDays(7),
            default => now()->toImmutable()->addDays(self::DECISION_DAYS),
        };
        // Depois de um atraso, as tentativas não saem coladas.
        $this->create($lead, $kind, BusinessTime::next($at->max(now()->addDay())), $anchor);
    }

    private function create(CrmLead $lead, SdrFollowUpKind $kind, CarbonInterface $dueAt, CarbonInterface $anchor): CrmFollowUp
    {
        return CrmFollowUp::create([
            'lead_id' => $lead->id,
            'kind' => $kind,
            'title' => $kind->title(),
            'due_at' => $dueAt,
            'anchor_at' => $anchor,
            'assigned_to' => $kind === SdrFollowUpKind::DECISION ? $this->person($lead) : null,
        ]);
    }

    private function person(CrmLead $lead): ?int
    {
        return $lead->assigned_to ?? CrmWhatsAppSetting::query()->first()?->notify_user_id;
    }

    /** @return Builder<CrmFollowUp> */
    private function pending(CrmLead $lead): Builder
    {
        return CrmFollowUp::query()->where('lead_id', $lead->id)->whereNull(['completed_at', 'sending_at']);
    }
}
