<?php

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Shared\Models\Concerns\HasUuid;
use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CrmPipelineStage extends Model
{
    use BelongsToTenant;
    use HasUuid;

    protected $table = 'crm_pipeline_stages';

    protected $fillable = [
        'name',
        'color',
        'outcome',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'outcome' => CrmStageOutcome::class,
            'position' => 'integer',
        ];
    }

    public function leads(): HasMany
    {
        return $this->hasMany(CrmLead::class, 'stage_id');
    }
}
