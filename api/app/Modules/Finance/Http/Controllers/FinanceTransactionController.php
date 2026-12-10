<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Enums\BillingStatus;
use App\Modules\Finance\Enums\TransactionStatus;
use App\Modules\Finance\Enums\TransactionType;
use App\Modules\Finance\Http\Requests\PayFinanceTransactionRequest;
use App\Modules\Finance\Http\Requests\StoreFinanceTransactionRequest;
use App\Modules\Finance\Http\Requests\UpdateFinanceTransactionRequest;
use App\Modules\Finance\Http\Resources\FinanceTransactionResource;
use App\Modules\Finance\Models\FinanceTransaction;
use App\Modules\Finance\Services\FinanceTransactionService;
use App\Modules\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FinanceTransactionController extends ApiController
{
    public function __construct(private readonly FinanceTransactionService $service) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'string', Rule::in(TransactionType::values())],
            'status' => ['nullable', 'string', Rule::in(TransactionStatus::values())],
            'overdue' => ['nullable', 'boolean'],
            'account_id' => ['nullable', 'uuid'],
            'category_id' => ['nullable', 'uuid'],
            'client_id' => ['nullable', 'uuid'],
            'project_id' => ['nullable', 'uuid'],
            'due_from' => ['nullable', 'date'],
            'due_to' => ['nullable', 'date'],
            'paid_from' => ['nullable', 'date'],
            'paid_to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return $this->paginated(FinanceTransactionResource::collection(
            $this->service->paginate($filters, (int) ($filters['per_page'] ?? 15)),
        ));
    }

    public function show(FinanceTransaction $transaction): JsonResponse
    {
        return $this->success(FinanceTransactionResource::make($this->service->load($transaction)));
    }

    public function store(StoreFinanceTransactionRequest $request): JsonResponse
    {
        return $this->created(
            FinanceTransactionResource::make($this->service->create($request->validated(), $request->user())),
            'Lançamento financeiro criado.',
        );
    }

    public function update(UpdateFinanceTransactionRequest $request, FinanceTransaction $transaction): JsonResponse
    {
        return $this->success(
            FinanceTransactionResource::make($this->service->update($transaction, $request->validated())),
            'Lançamento financeiro atualizado.',
        );
    }

    public function pay(PayFinanceTransactionRequest $request, FinanceTransaction $transaction): JsonResponse
    {
        return $this->success(
            FinanceTransactionResource::make($this->service->pay($transaction, $request->validated())),
            'Lançamento liquidado.',
        );
    }

    public function cancel(FinanceTransaction $transaction): JsonResponse
    {
        return $this->success(
            FinanceTransactionResource::make($this->service->cancel($transaction)),
            'Lançamento cancelado.',
        );
    }

    public function updateBillingStatus(Request $request, FinanceTransaction $transaction): JsonResponse
    {
        $validated = $request->validate([
            'billing_status' => ['required', 'string', Rule::in(BillingStatus::values())],
        ]);

        return $this->success(
            FinanceTransactionResource::make($this->service->updateBillingStatus($transaction, $validated['billing_status'])),
            'Status de cobrança atualizado.',
        );
    }

    public function destroy(FinanceTransaction $transaction): JsonResponse
    {
        $this->service->delete($transaction);

        return $this->success(null, 'Lançamento financeiro removido.');
    }
}
