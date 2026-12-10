<?php

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\BillingCycle;
use App\Modules\Finance\Enums\ContractStatus;
use App\Modules\Shared\Models\Concerns\HasUuid;
use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FinanceContract extends Model
{
    use BelongsToTenant;
    use HasUuid;
    use SoftDeletes;

    protected $table = 'finance_contracts';

    protected $fillable = [
        'client_id',
        'project_id',
        'account_id',
        'category_id',
        'created_by',
        'title',
        'amount',
        'billing_cycle',
        'status',
        'start_date',
        'end_date',
        'due_day',
        'cancelled_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'billing_cycle' => BillingCycle::class,
            'status' => ContractStatus::class,
            'amount' => 'decimal:2',
            'start_date' => 'date',
            'end_date' => 'date',
            'due_day' => 'integer',
            'cancelled_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id')->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id')->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinanceAccount::class, 'account_id')->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FinanceCategory::class, 'category_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function recurrences(): HasMany
    {
        return $this->hasMany(FinanceRecurrence::class, 'contract_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(FinanceTransaction::class, 'contract_id');
    }

    public function monthlyValue(): float
    {
        if ($this->status !== ContractStatus::ACTIVE || $this->billing_cycle === null) {
            return 0.0;
        }

        return round((float) $this->amount * $this->billing_cycle->monthlyFactor(), 2);
    }
}
