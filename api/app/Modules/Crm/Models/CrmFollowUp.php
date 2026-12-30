<?php

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Enums\SdrFollowUpKind;
use App\Modules\Shared\Models\Concerns\HasUuid;
use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use App\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmFollowUp extends Model
{
    use BelongsToTenant;
    use HasUuid;

    protected $table = 'crm_follow_ups';

    protected $fillable = [
        'lead_id',
        'assigned_to',
        'created_by',
        'title',
        'notes',
        'kind',
        'due_at',
        'anchor_at',
        'completed_at',
        'sending_at',
        'message_id',
        'notified_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => SdrFollowUpKind::class,
            'due_at' => 'datetime',
            'anchor_at' => 'datetime',
            'sending_at' => 'datetime',
            'completed_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(CrmLead::class, 'lead_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
