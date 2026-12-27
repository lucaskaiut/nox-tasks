<?php

namespace App\Modules\Mcp\Tools\Crm;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Crm\Enums\CrmStageOutcome;
use App\Modules\Crm\Http\Resources\CrmLeadResource;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Support\BrazilianPhone;
use App\Modules\Mcp\Support\WorkspaceTool;
use App\Modules\User\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_crm_leads')]
#[Description('Lista leads do CRM do tenant. Filtros: stage_id, status (open|qualified|won|lost), assigned_to, tag_id, converted, search. Paginado.')]
#[IsReadOnly]
class ListCrmLeads extends WorkspaceTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'stage_id' => $schema->string()->format('uuid'),
            'status' => $schema->string()->enum(CrmStageOutcome::values()),
            'assigned_to' => $schema->string()->format('uuid'),
            'tag_id' => $schema->string()->format('uuid'),
            'converted' => $schema->boolean(),
            'search' => $schema->string()->max(120),
            ...$this->paginationSchema($schema),
        ];
    }

    protected function availableTo(User $user): bool
    {
        return $user->hasPermission(Permission::CRM_READ);
    }

    protected function run(Request $request, User $user): array
    {
        $this->authorizePermission($user, Permission::CRM_READ);

        $filters = $request->validate([
            'stage_id' => ['nullable', 'uuid'],
            'status' => ['nullable', 'string', Rule::in(CrmStageOutcome::values())],
            'assigned_to' => ['nullable', 'uuid'],
            'tag_id' => ['nullable', 'uuid'],
            'converted' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = CrmLead::query()
            ->with(['stage', 'assignee', 'client', 'project', 'tags'])
            ->latest('created_at');

        if (! empty($filters['stage_id'])) {
            $query->whereHas('stage', fn ($q) => $q->where('uuid', $filters['stage_id']));
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['assigned_to'])) {
            $query->whereHas('assignee', fn ($q) => $q->where('uuid', $filters['assigned_to']));
        }
        if (! empty($filters['tag_id'])) {
            $query->whereHas('tags', fn ($q) => $q->where('uuid', $filters['tag_id']));
        }
        if (array_key_exists('converted', $filters) && $filters['converted'] !== null) {
            if ($filters['converted']) {
                $query->whereNotNull('client_id');
            } else {
                $query->whereNull('client_id');
            }
        }
        if (! empty($filters['search'])) {
            $term = '%'.trim($filters['search']).'%';
            // Acha pelo número em qualquer formato (com ou sem +55, traço e nono dígito).
            $phoneKey = BrazilianPhone::key($filters['search']);
            $query->where(function ($q) use ($term, $phoneKey): void {
                $q->where('name', 'like', $term)
                    ->orWhere('company_name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->when($phoneKey, fn ($q) => $q->orWhere('phone_key', $phoneKey));
            });
        }

        $this->usePage($filters['page'] ?? 1);

        return $this->page(
            $query->paginate($this->perPage($filters['per_page'] ?? null)),
            CrmLeadResource::class,
        );
    }
}
