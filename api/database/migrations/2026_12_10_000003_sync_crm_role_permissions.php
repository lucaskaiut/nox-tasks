<?php

use App\Modules\ACL\Enums\DefaultRole;
use App\Modules\ACL\Enums\Permission;
use App\Modules\ACL\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Concede as permissões do módulo CRM de forma aditiva ao papel Administrador
 * nos tenants existentes, com rollback limpo.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'crm.read',
        'crm.create',
        'crm.update',
        'crm.delete',
        'crm.manage',
    ];

    public function up(): void
    {
        $permissions = array_map(
            fn (string $value) => Permission::from($value),
            self::PERMISSIONS,
        );

        Role::withoutTenancy()
            ->where('name', DefaultRole::ADMINISTRATOR->value)
            ->chunkById(100, function ($roles) use ($permissions): void {
                foreach ($roles as $role) {
                    $role->grantPermissions(...$permissions);
                }
            });
    }

    public function down(): void
    {
        DB::table('role_permissions')
            ->whereIn('permission', self::PERMISSIONS)
            ->delete();
    }
};
