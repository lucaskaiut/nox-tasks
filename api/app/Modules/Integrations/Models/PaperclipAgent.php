<?php

namespace App\Modules\Integrations\Models;

use App\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaperclipAgent extends Model
{
    protected $table = 'paperclip_agents';

    protected $fillable = [
        'paperclip_id',
        'name',
        'role',
        'title',
        'status',
        'reports_to',
        'current_task',
        'user_id',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'current_task' => 'array',
            'last_seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function runs(): HasMany
    {
        return $this->hasMany(PaperclipRun::class, 'agent_id', 'paperclip_id');
    }
}
