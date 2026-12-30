<?php

namespace App\Modules\Crm\Jobs;

use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Services\CrmSdrService;
use App\Modules\Tenant\Support\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Responde ao lead depois de uma pausa curta, para juntar mensagens seguidas. */
class AnswerLead implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Menor que o retry_after da fila (90 s): a mesma resposta não roda duas vezes. */
    public int $timeout = 85;

    public int $backoff = 30;

    public function __construct(public readonly int $leadId) {}

    public function handle(CrmSdrService $sdr, CurrentTenant $tenant): void
    {
        $this->withLead($tenant, fn (CrmLead $lead) => $sdr->answer($lead));
    }

    public function failed(?Throwable $e): void
    {
        $this->withLead(app(CurrentTenant::class), fn (CrmLead $lead) => app(CrmSdrService::class)->crashed($lead));
    }

    private function withLead(CurrentTenant $tenant, callable $callback): void
    {
        $lead = CrmLead::query()->withoutTenancy()->with('tenant')->find($this->leadId);
        if ($lead === null) {
            return;
        }

        $previous = $tenant->tenant();
        $tenant->set($lead->tenant);
        try {
            $callback($lead);
        } finally {
            $previous === null ? $tenant->forget() : $tenant->set($previous);
        }
    }
}
