<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retiro de entrega con costo de envío y de cupones (2026-12-12).
 *
 * El Sprint 3 quedó con caja y pago único. Se borran las dos tablas, las
 * columnas que agregaban en `ventas` y los permisos de Spatie. Las ventas
 * históricas conservan su total: el descuento por cupón y el costo de envío
 * ya estaban sumados ahí.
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

        foreach (['descuento_cupon', 'costo_envio', 'tipo_entrega'] as $columna) {
            if (Schema::hasColumn('ventas', $columna)) {
                Schema::table('ventas', function (Blueprint $table) use ($columna) {
                    $table->dropColumn($columna);
                });
            }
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

        if (! Schema::hasColumn('ventas', 'tipo_entrega')) {
            Schema::table('ventas', function (Blueprint $table) {
                $table->string('tipo_entrega', 20)->default('retiro');
            });
        }

        if (! Schema::hasColumn('ventas', 'costo_envio')) {
            Schema::table('ventas', function (Blueprint $table) {
                $table->decimal('costo_envio', 10, 2)->default(0);
            });
        }

        if (! Schema::hasColumn('ventas', 'cupon_id')) {
            Schema::table('ventas', function (Blueprint $table) {
                $table->foreignId('cupon_id')->nullable()->constrained('cupones')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('ventas', 'descuento_cupon')) {
            Schema::table('ventas', function (Blueprint $table) {
                $table->decimal('descuento_cupon', 10, 2)->default(0);
            });
        }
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

        $ids = DB::table('permissions')
            ->whereIn('name', [
                'ver cupones', 'crear cupones', 'editar cupones', 'eliminar cupones',
                'ver tarifas', 'crear tarifas', 'editar tarifas', 'eliminar tarifas',
            ])
            ->pluck('id');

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
};
