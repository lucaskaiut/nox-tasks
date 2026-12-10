<?php

namespace App\Modules\Workspace\Models;

use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppInboundEvent extends Model
{
    use BelongsToTenant;

    protected $table = 'whatsapp_inbound_events';

    protected $fillable = [
        'event_type',
        'external_message_id',
        'task_id',
        'comment_id',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function comment(): BelongsTo
    {
        return $this->belongsTo(TaskComment::class, 'comment_id');
    }
}
