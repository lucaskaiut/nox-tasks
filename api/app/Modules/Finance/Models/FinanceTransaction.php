<?php

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\BillingStatus;
use App\Modules\Finance\Enums\TransactionStatus;
use App\Modules\Finance\Enums\TransactionType;
use App\Modules\Shared\Models\Concerns\HasUuid;
use App\Modules\Tenant\Models\Concerns\BelongsToTenant;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FinanceTransaction extends Model
{
    use BelongsToTenant;
    use HasUuid;
    use SoftDeletes;

    protected $table = 'finance_transactions';

    protected $fillable = [
        'account_id',
        'category_id',
        'client_id',
        'project_id',
        'contract_id',
        'recurrence_id',
        'created_by',
        'type',
        'status',
        'billing_status',
        'billing_sent_at',
        'description',
        'amount',
        'due_date',
        'paid_at',
        'competence_date',
        'competence_key',
        'reference',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'status' => TransactionStatus::class,
            'billing_status' => BillingStatus::class,
            'billing_sent_at' => 'datetime',
            'amount' => 'decimal:2',
            'due_date' => 'date',
            'paid_at' => 'date',
            'competence_date' => 'date',
        ];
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

    public function contract(): BelongsTo
    {
        return $this->belongsTo(FinanceContract::class, 'contract_id')->withTrashed();
    }

    public function recurrence(): BelongsTo
    {
        return $this->belongsTo(FinanceRecurrence::class, 'recurrence_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function effectiveBillingStatus(): ?BillingStatus
    {
        if ($this->status === TransactionStatus::PAID) {
            return BillingStatus::PAID;
        }

        if ($this->billing_status === null) {
            return null;
        }

        if (
            $this->status === TransactionStatus::PENDING
            && $this->due_date !== null
            && $this->due_date->isBefore(today())
            && in_array($this->billing_status, [BillingStatus::PENDING, BillingStatus::SENT], true)
        ) {
            return BillingStatus::OVERDUE;
        }

        return $this->billing_status;
    }
}
