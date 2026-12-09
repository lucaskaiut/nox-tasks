<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Enums\TransactionType;
use App\Modules\Finance\Http\Requests\StoreFinanceCategoryRequest;
use App\Modules\Finance\Http\Requests\UpdateFinanceCategoryRequest;
use App\Modules\Finance\Http\Resources\FinanceCategoryResource;
use App\Modules\Finance\Models\FinanceCategory;
use App\Modules\Finance\Services\FinanceCategoryService;
use App\Modules\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FinanceCategoryController extends ApiController
{
    public function __construct(private readonly FinanceCategoryService $service) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'string', Rule::in(TransactionType::values())],
            'is_active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return $this->paginated(FinanceCategoryResource::collection(
            $this->service->paginate($filters, (int) ($filters['per_page'] ?? 50)),
        ));
    }

    public function show(FinanceCategory $category): JsonResponse
    {
        return $this->success(FinanceCategoryResource::make($category));
    }

    public function store(StoreFinanceCategoryRequest $request): JsonResponse
    {
        return $this->created(
            FinanceCategoryResource::make($this->service->create($request->validated())),
            'Categoria financeira criada.',
        );
    }

    public function update(UpdateFinanceCategoryRequest $request, FinanceCategory $category): JsonResponse
    {
        return $this->success(
            FinanceCategoryResource::make($this->service->update($category, $request->validated())),
            'Categoria financeira atualizada.',
        );
    }

    public function destroy(FinanceCategory $category): JsonResponse
    {
        $this->service->delete($category);

        return $this->success(null, 'Categoria financeira removida.');
    }
}
