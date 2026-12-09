<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\FinanceCategory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class FinanceCategoryService
{
    private const FIELDS = ['name', 'type', 'color', 'is_active'];

    /**
     * @param  array{search?: ?string, type?: ?string, is_active?: ?bool}  $filters
     */
    public function paginate(array $filters = [], int $perPage = 50): LengthAwarePaginator
    {
        $search = $filters['search'] ?? null;

        return FinanceCategory::query()
            ->when(filled($filters['type'] ?? null), fn (Builder $q) => $q->where('type', $filters['type']))
            ->when(array_key_exists('is_active', $filters) && $filters['is_active'] !== null, fn (Builder $q) => $q->where('is_active', (bool) $filters['is_active']))
            ->when(filled($search), fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('type')
            ->orderBy('name')
            ->paginate(min(max($perPage, 1), 100));
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(array $data): FinanceCategory
    {
        $this->ensureUniqueName($data['name'], $data['type']);

        $category = new FinanceCategory(Arr::only($data, self::FIELDS));
        $category->color ??= '#71717a';
        $category->is_active ??= true;
        $category->save();

        return $category;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(FinanceCategory $category, array $data): FinanceCategory
    {
        $newType = $data['type'] ?? $category->type->value;
        $newName = $data['name'] ?? $category->name;

        if ($newType !== $category->type->value && $category->transactions()->withTrashed()->exists()) {
            throw ValidationException::withMessages([
                'type' => ['Não é possível alterar o tipo de uma categoria com lançamentos vinculados.'],
            ]);
        }

        $this->ensureUniqueName($newName, $newType, $category->getKey());

        $category->fill(Arr::only($data, self::FIELDS));
        $category->save();

        return $category->refresh();
    }

    public function delete(FinanceCategory $category): void
    {
        $category->delete();
    }

    /**
     * @throws ValidationException
     */
    private function ensureUniqueName(string $name, string $type, ?int $ignoreId = null): void
    {
        $exists = FinanceCategory::query()
            ->where('type', $type)
            ->where('name', $name)
            ->when($ignoreId !== null, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => ['Já existe uma categoria com este nome para o tipo informado.'],
            ]);
        }
    }
}
