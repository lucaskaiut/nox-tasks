<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Enums\BillingCycle;
use App\Modules\Finance\Enums\ContractStatus;
use App\Modules\Finance\Http\Requests\StoreFinanceContractRequest;
use App\Modules\Finance\Http\Requests\UpdateFinanceContractRequest;
use App\Modules\Finance\Http\Resources\FinanceContractResource;
use App\Modules\Finance\Models\FinanceContract;
use App\Modules\Finance\Services\FinanceContractService;
use App\Modules\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FinanceContractController extends ApiController
{
    public function __construct(private readonly FinanceContractService $service) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in(ContractStatus::values())],
            'billing_cycle' => ['nullable', 'string', Rule::in(BillingCycle::values())],
            'client_id' => ['nullable', 'uuid'],
            'project_id' => ['nullable', 'uuid'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return $this->paginated(FinanceContractResource::collection(
            $this->service->paginate($filters, (int) ($filters['per_page'] ?? 15)),
        ));
    }

    public function show(FinanceContract $contract): JsonResponse
    {
        return $this->success(FinanceContractResource::make($this->service->load($contract)));
    }

    public function store(StoreFinanceContractRequest $request): JsonResponse
    {
        return $this->created(
            FinanceContractResource::make($this->service->create($request->validated(), $request->user())),
            'Contrato financeiro criado.',
        );
    }

    public function update(UpdateFinanceContractRequest $request, FinanceContract $contract): JsonResponse
    {
        return $this->success(
            FinanceContractResource::make($this->service->update($contract, $request->validated())),
            'Contrato financeiro atualizado.',
        );
    }

    public function cancel(FinanceContract $contract): JsonResponse
    {
        return $this->success(
            FinanceContractResource::make($this->service->cancel($contract)),
            'Contrato financeiro cancelado.',
        );
    }

    public function destroy(FinanceContract $contract): JsonResponse
    {
        $this->service->delete($contract);

        return $this->success(null, 'Contrato financeiro removido.');
    }
}
