<?php

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Support\BrazilianPhone;
use App\Modules\Shared\Models\Concerns\HasUuid;
use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CrmLead extends Model
{
    use BelongsToTenant;
    use HasUuid;
    use SoftDeletes;

    /** Origem dos leads da lista de prospecção por WhatsApp. */
    public const SOURCE_WHATSAPP_PROSPECTING = 'prospeccao-whatsapp';

    /** Origem de quem escreveu primeiro para o número comercial. */
    public const SOURCE_WHATSAPP_INBOUND = 'whatsapp';

    protected $table = 'crm_leads';

    protected $fillable = [
        'stage_id',
        'assigned_to',
        'created_by',
        'client_id',
        'project_id',
        'name',
        'company_name',
        'email',
        'phone',
        'source',
        'segment',
        'city',
        'website',
        'source_url',
        'external_ref',
        'status',
        'estimated_value',
        'notes',
        'whatsapp_message',
        'attribution',
        'lost_reason',
        'stage_changed_at',
        'last_activity_at',
        'whatsapp_sent_at',
        'converted_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => CrmStageOutcome::class,
            'estimated_value' => 'decimal:2',
            'attribution' => 'array',
            'stage_changed_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'whatsapp_sent_at' => 'datetime',
            'converted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (CrmLead $lead): void {
            if ($lead->isDirty('phone')) {
                $lead->setAttribute('phone_key', BrazilianPhone::key($lead->phone));
            }
        });
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(CrmPipelineStage::class, 'stage_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id')->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id')->withTrashed();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CrmLeadActivity::class, 'lead_id')->latest('created_at');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(CrmLeadTag::class, 'crm_lead_tag', 'lead_id', 'tag_id');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(CrmFollowUp::class, 'lead_id')->orderBy('due_at');
    }

    public function whatsappMessages(): HasMany
    {
        return $this->hasMany(CrmWhatsAppMessage::class, 'lead_id');
    }

    public function isConverted(): bool
    {
        return $this->client_id !== null || $this->converted_at !== null;
    }
}
