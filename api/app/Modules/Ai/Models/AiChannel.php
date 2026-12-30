<?php

namespace App\Modules\Ai\Models;

use App\Modules\Ai\DTOs\AiGatewayHealth;
use App\Modules\Shared\Models\Concerns\HasUuid;
use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use App\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiChannel extends Model
{
    use BelongsToTenant;
    use HasUuid;

    protected $table = 'ai_channels';

    protected $fillable = [
        'name',
        'driver',
        'model',
        'credential',
        'credential_expires_at',
        'credential_warned_days',
        'credential_user_id',
        'is_active',
        'checked_at',
        'check_ok',
        'check_message',
    ];

    protected $hidden = ['credential'];

    protected function casts(): array
    {
        return [
            'credential' => 'encrypted',
            'credential_expires_at' => 'datetime',
            'credential_warned_days' => 'integer',
            'is_active' => 'boolean',
            'checked_at' => 'datetime',
            'check_ok' => 'boolean',
        ];
    }

    public function credentialUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'credential_user_id')->withTrashed();
    }

    public function recordCheck(AiGatewayHealth $health): void
    {
        $this->update(['checked_at' => now(), 'check_ok' => $health->ok, 'check_message' => Str::limit($health->message, 250, '')]);
    }
}
