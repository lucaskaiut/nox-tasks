<?php

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Enums\SdrAction;
use App\Modules\Crm\Enums\SdrRunStatus;
use App\Modules\Shared\Models\Concerns\HasUuid;
use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma decisão do SDR sobre a última mensagem do lead. */
class CrmSdrRun extends Model
{
    use BelongsToTenant;
    use HasUuid;

    protected $table = 'crm_sdr_runs';

    protected $fillable = [
        'lead_id',
        'trigger_message_id',
        'round',
        'status',
        'action',
        'text',
        'reason',
        'closes',
        'call_back_at',
        'warning',
        'attempts',
        'model',
        'input_tokens',
        'output_tokens',
        'message_id',
        'decided_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => SdrRunStatus::class,
            'action' => SdrAction::class,
            'closes' => 'boolean',
            'call_back_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(CrmLead::class, 'lead_id');
    }

    public function trigger(): BelongsTo
    {
        return $this->belongsTo(CrmWhatsAppMessage::class, 'trigger_message_id');
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(CrmWhatsAppMessage::class, 'message_id');
    }
}
