<?php

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Enums\SdrState;
use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmSdrConversation extends Model
{
    use BelongsToTenant;

    protected $table = 'crm_sdr_conversations';

    protected $fillable = ['lead_id', 'state', 'reason', 'summary', 'round'];

    protected $attributes = ['round' => 1];

    protected function casts(): array
    {
        return ['state' => SdrState::class, 'round' => 'integer'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(CrmLead::class, 'lead_id');
    }
}
