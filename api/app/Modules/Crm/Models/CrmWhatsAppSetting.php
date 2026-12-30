<?php

namespace App\Modules\Crm\Models;

use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use App\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmWhatsAppSetting extends Model
{
    use BelongsToTenant;

    protected $table = 'crm_whatsapp_settings';

    protected $fillable = [
        'phone_number_id',
        'falow_account_id',
        'falow_token',
        'notify_user_id',
        'active_since',
        'checked_at',
        'check_error',
    ];

    protected $hidden = ['falow_token'];

    protected function casts(): array
    {
        return [
            'falow_token' => 'encrypted',
            'active_since' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }

    public function notifyUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'notify_user_id');
    }
}
