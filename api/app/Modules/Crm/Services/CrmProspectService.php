<?php

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Enums\CrmActivityType;
use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Crm\Support\BrazilianPhone;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\WhatsAppClientPhone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lista de prospecção por WhatsApp: entrada em lote sem repetir telefone e registro do envio manual.
 */
class CrmProspectService
{
    /**
     * @param  list<array<string, mixed>>  $prospects
     * @return array{created: Collection<int, CrmLead>, skipped: list<array{index: int, company_name: string, phone: string, reason: string}>}
     */
    public function import(array $prospects, ?User $actor): array
    {
        return DB::transaction(function () use ($prospects, $actor): array {
            $clientKeys = $this->clientPhoneKeys();
            $stage = $this->openStages()->first();
            $created = collect();
            $skipped = [];

            foreach ($prospects as $index => $data) {
                $key = BrazilianPhone::key($data['phone']);
                $reason = match (true) {
                    $key === null => 'invalid_phone',
                    isset($clientKeys[$key]) => 'client',
                    // Inclui removidos: quem saiu da lista não volta.
                    CrmLead::withTrashed()->where('phone_key', $key)->exists() => 'duplicate',
                    default => null,
                };

                if ($reason !== null) {
                    $skipped[] = ['index' => $index, 'company_name' => $data['company_name'], 'phone' => $data['phone'], 'reason' => $reason];

                    continue;
                }

                $now = now();
                $lead = CrmLead::create([
                    ...$data,
                    'name' => $data['name'] ?? $data['company_name'],
                    'source' => CrmLead::SOURCE_WHATSAPP_PROSPECTING,
                    'stage_id' => $stage?->id,
                    'status' => CrmStageOutcome::OPEN,
                    'created_by' => $actor?->id,
                    'stage_changed_at' => $stage ? $now : null,
                    'last_activity_at' => $now,
                ]);
                $this->log($lead, $actor, CrmActivityType::SYSTEM, 'Adicionado à lista de prospecção por WhatsApp.');
                $created->push($lead);
            }

            return ['created' => $created, 'skipped' => $skipped];
        });
    }

    public function markSent(CrmLead $lead, ?User $actor): CrmLead
    {
        return DB::transaction(function () use ($lead, $actor): CrmLead {
            $lead = CrmLead::query()->lockForUpdate()->findOrFail($lead->id);
            if ($lead->whatsapp_sent_at !== null) {
                return $lead;
            }

            $now = now();
            $data = ['whatsapp_sent_at' => $now, 'last_activity_at' => $now];
            $stages = $this->openStages();

            // Só avança quem ainda está na entrada do funil: "Contatado" ou, se não existir, a segunda etapa aberta.
            if ($lead->stage_id === null || $lead->stage_id === $stages->first()?->id) {
                $next = $stages->firstWhere('name', 'Contatado') ?? $stages->get(1);
                if ($next !== null) {
                    $data += ['stage_id' => $next->id, 'status' => $next->outcome, 'stage_changed_at' => $now];
                }
            }

            $lead->update($data);
            $this->log($lead, $actor, CrmActivityType::WHATSAPP, 'Primeira mensagem enviada pelo WhatsApp.');

            return $lead;
        });
    }

    public function undoSent(CrmLead $lead, ?User $actor): CrmLead
    {
        return DB::transaction(function () use ($lead, $actor): CrmLead {
            $lead = CrmLead::query()->lockForUpdate()->findOrFail($lead->id);
            if ($lead->whatsapp_sent_at === null) {
                return $lead;
            }

            $first = $this->openStages()->first();
            $lead->update([
                'whatsapp_sent_at' => null,
                'stage_id' => $first?->id,
                'status' => CrmStageOutcome::OPEN,
                'stage_changed_at' => now(),
            ]);
            $this->log($lead, $actor, CrmActivityType::SYSTEM, 'Envio pelo WhatsApp desfeito: voltou para a lista.');

            return $lead;
        });
    }

    public function discard(CrmLead $lead, string $reason, ?User $actor): CrmLead
    {
        return DB::transaction(function () use ($lead, $reason, $actor): CrmLead {
            $stage = CrmPipelineStage::query()->where('outcome', CrmStageOutcome::LOST)->orderBy('position')->first();
            $now = now();
            $lead->update([
                'stage_id' => $stage?->id ?? $lead->stage_id,
                'status' => CrmStageOutcome::LOST,
                'lost_reason' => $reason,
                'stage_changed_at' => $now,
                'last_activity_at' => $now,
            ]);
            $this->log($lead, $actor, CrmActivityType::SYSTEM, "Descartado da lista de WhatsApp: {$reason}");

            return $lead;
        });
    }

    /**
     * @return Collection<int, CrmPipelineStage>
     */
    private function openStages(): Collection
    {
        return CrmPipelineStage::query()->where('outcome', CrmStageOutcome::OPEN)->orderBy('position')->orderBy('id')->get();
    }

    /**
     * @return array<string, int>
     */
    private function clientPhoneKeys(): array
    {
        return Client::query()->whereNotNull('phone')->pluck('phone')
            ->concat(WhatsAppClientPhone::query()->pluck('phone_normalized'))
            ->map(fn (?string $phone) => BrazilianPhone::key($phone))
            ->filter()
            ->flip()
            ->all();
    }

    private function log(CrmLead $lead, ?User $actor, CrmActivityType $type, string $body): void
    {
        CrmLeadActivity::create(['lead_id' => $lead->id, 'user_id' => $actor?->id, 'type' => $type, 'body' => $body]);
    }
}
