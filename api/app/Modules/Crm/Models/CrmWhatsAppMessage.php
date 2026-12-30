<?php

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Enums\CrmMessageAuthor;
use App\Modules\Crm\Enums\CrmMessageStatus;
use App\Modules\Shared\Models\Concerns\HasUuid;
use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmWhatsAppMessage extends Model
{
    use BelongsToTenant;
    use HasUuid;

    protected $table = 'crm_whatsapp_messages';

    protected $fillable = [
        'lead_id',
        'phone_number_id',
        'contact_phone',
        'external_id',
        'falow_message_id',
        'author',
        'type',
        'body',
        'transcription',
        'status',
        'error',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'author' => CrmMessageAuthor::class,
            'status' => CrmMessageStatus::class,
            'occurred_at' => 'datetime',
        ];
    }

    /** O que foi dito, por escrito ou em áudio. */
    public function text(): ?string
    {
        return trim($this->body."\n".$this->transcription) ?: null;
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(CrmLead::class, 'lead_id');
    }
}
