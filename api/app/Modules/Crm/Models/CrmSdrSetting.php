<?php

namespace App\Modules\Crm\Models;

use App\Modules\Ai\Models\AiChannel;
use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmSdrSetting extends Model
{
    use BelongsToTenant;

    public const DRAFT = 'draft';

    public const AUTO = 'auto';

    protected $table = 'crm_sdr_settings';

    protected $fillable = [
        'ai_channel_id',
        'enabled',
        'mode',
        'follow_ups',
        'instructions',
        'offers',
        'max_replies_per_lead',
        'max_replies_per_day',
    ];

    protected $attributes = [
        'enabled' => false,
        'mode' => self::DRAFT,
        'follow_ups' => true,
        'max_replies_per_lead' => 15,
        'max_replies_per_day' => 100,
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'follow_ups' => 'boolean',
            'offers' => 'array',
            'max_replies_per_lead' => 'integer',
            'max_replies_per_day' => 'integer',
        ];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(AiChannel::class, 'ai_channel_id');
    }
}
