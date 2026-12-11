<?php

namespace App\Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaperclipRun extends Model
{
    protected $table = 'paperclip_runs';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'agent_id',
        'status',
        'source',
        'created_at_source',
        'started_at',
        'finished_at',
        'task_identifier',
        'task_title',
        'input_tokens',
        'output_tokens',
        'summary',
    ];

    protected function casts(): array
    {
        return [
            'created_at_source' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(PaperclipAgent::class, 'agent_id', 'paperclip_id');
    }
}
