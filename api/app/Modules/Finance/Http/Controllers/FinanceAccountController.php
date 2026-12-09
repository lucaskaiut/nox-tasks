<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Enums\AccountType;
use App\Modules\Finance\Http\Requests\StoreFinanceAccountRequest;
use App\Modules\Finance\Http\Requests\UpdateFinanceAccountRequest;
use App\Modules\Finance\Http\Resources\FinanceAccountResource;
use App\Modules\Finance\Models\FinanceAccount;
use App\Modules\Finance\Services\FinanceAccountService;
use App\Modules\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FinanceAccountController extends ApiController
{
    public function __construct(private readonly FinanceAccountService $service) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'string', Rule::in(AccountType::values())],
            'is_active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return $this->paginated(FinanceAccountResource::collection(
            $this->service->paginate($filters, (int) ($filters['per_page'] ?? 15)),
        ));
    }

    public function show(FinanceAccount $account): JsonResponse
    {
        return $this->success(FinanceAccountResource::make($this->service->withBalance($account)));
    }

    public function store(StoreFinanceAccountRequest $request): JsonResponse
    {
        return $this->created(
            FinanceAccountResource::make($this->service->create($request->validated())),
            'Conta financeira criada.',
        );
    }

    public function update(UpdateFinanceAccountRequest $request, FinanceAccount $account): JsonResponse
    {
        return $this->success(
            FinanceAccountResource::make($this->service->update($account, $request->validated())),
            'Conta financeira atualizada.',
        );
    }

    public function destroy(FinanceAccount $account): JsonResponse
    {
        $this->service->delete($account);

        return $this->success(null, 'Conta financeira removida.');
    }
}
