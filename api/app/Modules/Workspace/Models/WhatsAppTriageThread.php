<?php

namespace App\Modules\Workspace\Models;

use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppTriageThread extends Model
{
    use BelongsToTenant;

    protected $table = 'whatsapp_triage_threads';

    protected $fillable = [
        'phone_normalized',
        'account_phone_number_id',
        'task_id',
        'contact_name',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
