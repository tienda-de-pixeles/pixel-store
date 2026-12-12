<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retiro de entrega con costo de envío y de cupones (2026-12-12).
 *
 * El Sprint 3 quedó con caja y pago único. Se borran las dos tablas de
 * configuración y los permisos, y en `ventas` solo se quita `cupon_id`: las
 * columnas `tipo_entrega`, `costo_envio` y `descuento_cupon` se conservan
 * porque describen pedidos ya registrados y su total no se toca.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('ventas', 'cupon_id')) {
            Schema::table('ventas', function (Blueprint $table) {
                $table->dropConstrainedForeignId('cupon_id');
            });
        }

        Schema::dropIfExists('cupones');
        Schema::dropIfExists('tarifas_envio');

        $this->borrarPermisos();
    }

    public function down(): void
    {
        if (! Schema::hasTable('tarifas_envio')) {
            Schema::create('tarifas_envio', function (Blueprint $table) {
                $table->id();
                $table->string('nombre', 120);
                $table->string('tipo', 20)->default('fija');
                $table->decimal('monto', 10, 2)->default(0);
                $table->decimal('monto_minimo', 10, 2)->nullable();
                $table->string('zona', 80)->nullable();
                $table->boolean('activo')->default(true);
                $table->timestamps();

                $table->index(['activo', 'tipo']);
            });
        }

        if (! Schema::hasTable('cupones')) {
            Schema::create('cupones', function (Blueprint $table) {
                $table->id();
                $table->string('codigo', 40)->unique();
                $table->string('tipo', 20)->default('porcentaje');
                $table->decimal('valor', 10, 2);
                $table->decimal('monto_minimo', 10, 2)->nullable();
                $table->unsignedInteger('usos_maximos')->nullable();
                $table->unsignedInteger('usos')->default(0);
                $table->timestamp('vigente_desde')->nullable();
                $table->timestamp('vigente_hasta')->nullable();
                $table->boolean('activo')->default(true);
                $table->timestamps();

                $table->index(['activo', 'vigente_hasta']);
            });
        }

        // `tipo_entrega`, `costo_envio` y `descuento_cupon` nunca se borraron.
        if (! Schema::hasColumn('ventas', 'cupon_id')) {
            Schema::table('ventas', function (Blueprint $table) {
                $table->foreignId('cupon_id')->nullable()->constrained('cupones')->nullOnDelete();
            });
        }

        $this->recrearPermisos();
    }

    /**
     * Los permisos viven en la base de cada entorno, no en el seeder: si quedan
     * sueltos, el panel de roles sigue ofreciéndolos.
     */
    private function borrarPermisos(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $ids = DB::table('permissions')->whereIn('name', $this->permisos())->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        if (Schema::hasTable('role_has_permissions')) {
            DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        }

        if (Schema::hasTable('model_has_permissions')) {
            DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        }

        DB::table('permissions')->whereIn('id', $ids)->delete();
    }

    /**
     * El rollback devuelve el panel al estado anterior: permisos creados y
     * asignados al Admin, que es como los deja `RoleSeeder`.
     */
    private function recrearPermisos(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $adminId = Schema::hasTable('roles')
            ? DB::table('roles')->where('name', 'Admin')->where('guard_name', 'web')->value('id')
            : null;

        foreach ($this->permisos() as $nombre) {
            $id = DB::table('permissions')
                ->where('name', $nombre)
                ->where('guard_name', 'web')
                ->value('id');

            if ($id === null) {
                $id = DB::table('permissions')->insertGetId([
                    'name' => $nombre,
                    'guard_name' => 'web',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($adminId !== null && Schema::hasTable('role_has_permissions')) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'permission_id' => $id,
                    'role_id' => $adminId,
                ]);
            }
        }
    }

    /**
     * @return array<int, string>
     */
    private function permisos(): array
    {
        return [
            'ver cupones', 'crear cupones', 'editar cupones', 'eliminar cupones',
            'ver tarifas', 'crear tarifas', 'editar tarifas', 'eliminar tarifas',
        ];
    }
};
