<?php

namespace App\Modules\Workspace\Models;

use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppClientPhone extends Model
{
    use BelongsToTenant;

    protected $table = 'whatsapp_client_phones';

    protected $fillable = [
        'client_id',
        'project_id',
        'phone_normalized',
        'label',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
