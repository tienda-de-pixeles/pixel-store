<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Solo permisos que algún código consulta: cada uno tiene Policy,
        // middleware o @can. Los de módulos que aún no existen (categorías,
        // marcas, atributos, respaldos, compatibilidad) se agregarán el día que
        // se construyan, no antes.
        $permisos = [
            'ver productos', 'crear productos', 'editar productos', 'eliminar productos',
            'ver inventario',
            'ver ubicaciones', 'crear ubicaciones', 'editar ubicaciones', 'eliminar ubicaciones',
            'ver clientes', 'crear clientes', 'editar clientes', 'eliminar clientes',
            'ver ventas', 'crear ventas', 'cancelar ventas',
            'ver cotizaciones', 'crear cotizaciones', 'editar cotizaciones', 'eliminar cotizaciones',
            'ver numeros-serie', 'editar numeros-serie',
            'ver devoluciones', 'crear devoluciones', 'aprobar devoluciones', 'rechazar devoluciones',
            'ver caja', 'crear caja',
            'ver reportes', 'exportar reportes',
            'ver proveedores', 'crear proveedores', 'editar proveedores', 'eliminar proveedores',
            'ver ordenes-compra', 'crear ordenes-compra', 'editar ordenes-compra', 'recibir ordenes-compra',
            'ver pedidos', 'confirmar pedidos', 'cancelar pedidos',
            'ver usuarios', 'crear usuarios', 'editar usuarios', 'eliminar usuarios',
            'ver facturacion', 'emitir facturacion', 'anular facturacion',
            'ver auditoria',
            'autorizar descuentos',
        ];

        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
        }

        // Los permisos retirados se borran para que no queden huérfanos: el
        // listado de arriba es la única fuente de verdad.
        Permission::whereNotIn('name', $permisos)->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Admin: todos los permisos
        $admin = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $admin->syncPermissions(Permission::all());

        // Vendedor: mostrador y pedidos web. No opera caja (solo Admin y Cajero).
        $vendedor = Role::firstOrCreate(['name' => 'Vendedor', 'guard_name' => 'web']);
        $vendedor->syncPermissions([
            'ver productos', 'ver clientes', 'crear clientes', 'editar clientes',
            'ver ventas', 'crear ventas',
            'ver cotizaciones', 'crear cotizaciones',
            'ver numeros-serie',
            'ver devoluciones', 'crear devoluciones',
            'ver reportes', 'ver pedidos', 'confirmar pedidos',
        ]);

        // Cajero
        $cajero = Role::firstOrCreate(['name' => 'Cajero', 'guard_name' => 'web']);
        $cajero->syncPermissions([
            'ver productos', 'ver clientes', 'editar clientes',
            'ver ventas', 'crear ventas', 'ver caja', 'crear caja',
        ]);

        // Inventario: catálogo, stock, series, ubicaciones y compras.
        $inventario = Role::firstOrCreate(['name' => 'Inventario', 'guard_name' => 'web']);
        $inventario->syncPermissions([
            'ver productos', 'crear productos', 'editar productos', 'eliminar productos',
            'ver inventario',
            'ver ubicaciones', 'crear ubicaciones', 'editar ubicaciones', 'eliminar ubicaciones',
            'ver clientes',
            'ver numeros-serie', 'editar numeros-serie',
            'ver reportes',
            'ver proveedores', 'crear proveedores', 'editar proveedores',
            'ver ordenes-compra', 'crear ordenes-compra', 'editar ordenes-compra', 'recibir ordenes-compra',
        ]);

        // Los clientes NO son usuarios del sistema: compran desde el catálogo
        // público y consultan su pedido con número + token. Por eso no existe
        // un rol 'Cliente'.

        // Límite de descuento autorizado por rol (HU-5.10).
        $descuentos = [
            'Admin' => 100,
            'Vendedor' => 10,
            'Cajero' => 5,
            'Inventario' => 0,
        ];

        foreach ($descuentos as $nombre => $maximo) {
            Role::where('name', $nombre)->update(['descuento_maximo' => $maximo]);
        }

        // Usuarios demo
        $adminUser = User::firstOrCreate(
            ['email' => 'admin@pixelstore.com'],
            [
                'name' => 'Administrador Pixel Store',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'activo' => true,
            ]
        );
        $adminUser->assignRole('Admin');

        $vendedorUser = User::firstOrCreate(
            ['email' => 'vendedor@pixelstore.com'],
            [
                'name' => 'Laura Vendedora',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'activo' => true,
            ]
        );
        $vendedorUser->assignRole('Vendedor');

        $inventarioUser = User::firstOrCreate(
            ['email' => 'inventario@pixelstore.com'],
            [
                'name' => 'Miguel Inventario',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'activo' => true,
            ]
        );
        $inventarioUser->assignRole('Inventario');

        $cajeroUser = User::firstOrCreate(
            ['email' => 'cajero@pixelstore.com'],
            [
                'name' => 'Sofía Cajera',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'activo' => true,
            ]
        );
        $cajeroUser->assignRole('Cajero');

        $this->command->info('✅ Roles, permisos y usuarios demo creados.');
        $this->command->info('   Admin:      admin@pixelstore.com / password');
        $this->command->info('   Vendedor:   vendedor@pixelstore.com / password');
        $this->command->info('   Inventario: inventario@pixelstore.com / password');
        $this->command->info('   Cajero:     cajero@pixelstore.com / password');
    }
}
