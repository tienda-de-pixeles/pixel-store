<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Quita el rol 'Cliente'.
 *
 * Los clientes no son usuarios: compran desde el catálogo público y consultan
 * su pedido con número + token. El rol además daba 'ver cotizaciones' a nivel
 * global, así que quien lo tuviera veía las cotizaciones de todos los clientes.
 *
 * Los usuarios que lo tuvieran quedan sin ese rol (y sin panel si no tienen
 * otro); el admin los ve en Admin → Usuarios.
 */
return new class extends Migration
{
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $rol = Role::query()
            ->where('name', 'Cliente')
            ->where('guard_name', 'web')
            ->first();

        if ($rol === null) {
            return;
        }

        DB::table('model_has_roles')->where('role_id', $rol->id)->delete();
        $rol->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Role::firstOrCreate(['name' => 'Cliente', 'guard_name' => 'web']);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
