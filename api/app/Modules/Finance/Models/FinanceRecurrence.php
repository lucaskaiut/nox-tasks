<?php

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\RecurrenceFrequency;
use App\Modules\Finance\Enums\TransactionType;
use App\Modules\Shared\Models\Concerns\HasUuid;
use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FinanceRecurrence extends Model
{
    use BelongsToTenant;
    use HasUuid;
    use SoftDeletes;

    protected $table = 'finance_recurrences';

    protected $fillable = [
        'contract_id',
        'account_id',
        'category_id',
        'client_id',
        'project_id',
        'created_by',
        'type',
        'description',
        'amount',
        'frequency',
        'due_day',
        'start_date',
        'end_date',
        'is_active',
        'last_generated_competence',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'frequency' => RecurrenceFrequency::class,
            'amount' => 'decimal:2',
            'due_day' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(FinanceContract::class, 'contract_id')->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'account_id')->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FinanceCategory::class, 'category_id')->withTrashed();
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id')->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(FinanceTransaction::class, 'recurrence_id');
    }

    public function monthlyValue(): float
    {
        if (! $this->is_active || $this->frequency === null) {
            return 0.0;
        }

        return round((float) $this->amount * $this->frequency->monthlyFactor(), 2);
    }
}
