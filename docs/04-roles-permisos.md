# 04 — Roles y Permisos

Sistema de autorización basado en Spatie Laravel-Permission.

**Regla del sistema: los permisos deciden a qué se accede.** El rol solo define la
etiqueta visible, el descuento máximo autorizado y la pantalla de inicio. Ningún
control nuevo debe gatear por `hasRole()`.

---

## 👥 Roles del sistema

| Rol | Descripción | Acceso | Permisos |
|---|---|---|:-:|
| 👑 **Admin** | Dueño / Gerente | Todo (super-admin vía `Gate::before`) | 50 (todos) |
| 💼 **Vendedor** | Personal de ventas | Ventas, clientes, cotizaciones, devoluciones, pedidos | 14 |
| 💰 **Cajero** | Encargado de caja | Ventas, clientes, caja | 7 |
| 📦 **Inventario** | Encargado de almacén | Productos, stock, ubicaciones, series, proveedores, compras | 20 |

> 🧑 **Los clientes no son usuarios del sistema.** Compran desde el catálogo público
> y consultan su pedido con número + token. No se crean cuentas para ellos, así que
> no existe un rol `Cliente`.

---

## 🔑 Permisos por módulo

**50 permisos** en total. Cada uno se usa en una Policy, un middleware o un `@can`.
Los permisos de módulos que todavía no existen (categorías, marcas, atributos,
respaldos, compatibilidad) **no** se crean: se agregan el día que se construya la
pantalla.

La fuente de verdad es `database/seeders/RoleSeeder.php`. El seeder borra de la
base cualquier permiso que ya no esté en su lista.

### Inventario / Catálogo

| Permiso | Admin | Vendedor | Cajero | Inventario |
|---|:-:|:-:|:-:|:-:|
| `ver productos` | ✅ | ✅ | ✅ | ✅ |
| `crear productos` | ✅ | — | — | ✅ |
| `editar productos` | ✅ | — | — | ✅ |
| `eliminar productos` | ✅ | — | — | ✅ |
| `ver inventario` | ✅ | — | — | ✅ |
| `ver ubicaciones` | ✅ | — | — | ✅ |
| `crear ubicaciones` | ✅ | — | — | ✅ |
| `editar ubicaciones` | ✅ | — | — | ✅ |
| `eliminar ubicaciones` | ✅ | — | — | ✅ |

### Ventas y operaciones

| Permiso | Admin | Vendedor | Cajero | Inventario |
|---|:-:|:-:|:-:|:-:|
| `ver ventas` | ✅ | ✅ | ✅ | — |
| `crear ventas` | ✅ | ✅ | ✅ | — |
| `cancelar ventas` | ✅ | — | — | — |
| `ver cotizaciones` | ✅ | ✅ | — | — |
| `crear cotizaciones` | ✅ | ✅ | — | — |
| `editar cotizaciones` | ✅ | — | — | — |
| `eliminar cotizaciones` | ✅ | — | — | — |
| `ver numeros-serie` | ✅ | ✅ | — | ✅ |
| `editar numeros-serie` | ✅ | — | — | ✅ |
| `ver devoluciones` | ✅ | ✅ | — | — |
| `crear devoluciones` | ✅ | ✅ | — | — |
| `aprobar devoluciones` | ✅ | — | — | — |
| `rechazar devoluciones` | ✅ | — | — | — |
| `ver caja` | ✅ | — | ✅ | — |
| `crear caja` | ✅ | — | ✅ | — |
| `ver reportes` | ✅ | ✅ | — | ✅ |
| `exportar reportes` | ✅ | — | — | — |

### Compras

| Permiso | Admin | Vendedor | Cajero | Inventario |
|---|:-:|:-:|:-:|:-:|
| `ver proveedores` | ✅ | — | — | ✅ |
| `crear proveedores` | ✅ | — | — | ✅ |
| `editar proveedores` | ✅ | — | — | ✅ |
| `eliminar proveedores` | ✅ | — | — | — |
| `ver ordenes-compra` | ✅ | — | — | ✅ |
| `crear ordenes-compra` | ✅ | — | — | ✅ |
| `editar ordenes-compra` | ✅ | — | — | ✅ |
| `recibir ordenes-compra` | ✅ | — | — | ✅ |

### Clientes y pedidos

| Permiso | Admin | Vendedor | Cajero | Inventario |
|---|:-:|:-:|:-:|:-:|
| `ver clientes` | ✅ | ✅ | ✅ | ✅ |
| `crear clientes` | ✅ | ✅ | — | — |
| `editar clientes` | ✅ | ✅ | ✅ | — |
| `eliminar clientes` | ✅ | — | — | — |
| `ver pedidos` | ✅ | ✅ | — | — |
| `confirmar pedidos` | ✅ | ✅ | — | — |
| `cancelar pedidos` | ✅ | — | — | — |

### Administración

| Permiso | Admin | Vendedor | Cajero | Inventario |
|---|:-:|:-:|:-:|:-:|
| `ver usuarios` | ✅ | — | — | — |
| `crear usuarios` | ✅ | — | — | — |
| `editar usuarios` | ✅ | — | — | — |
| `eliminar usuarios` | ✅ | — | — | — |
| `ver facturacion` | ✅ | — | — | — |
| `emitir facturacion` | ✅ | — | — | — |
| `anular facturacion` | ✅ | — | — | — |
| `ver auditoria` | ✅ | — | — | — |
| `autorizar descuentos` | ✅ | — | — | — |

---

## 🛡️ Cómo se aplica la autorización

### 1. Gate::before (super-admin)

En `AppServiceProvider`:

```php
Gate::before(function ($user, $ability) {
    if ($user->hasRole('Admin')) {
        return true; // Admin puede TODO
    }
});
```

Esto significa que **Admin nunca necesita verificar permisos** — los tiene todos.

### 2. Policies (por recurso)

Cada modelo importante tiene una Policy:

```php
class ProductoPolicy
{
    public function viewAny(User $user): bool { return $user->can('ver productos'); }
    public function view(User $user, Producto $p): bool { return $user->can('ver productos'); }
    public function create(User $user): bool { return $user->can('crear productos'); }
    public function update(User $user, Producto $p): bool { return $user->can('editar productos'); }
    public function delete(User $user, Producto $p): bool { return $user->can('eliminar productos'); }
}
```

Registrada en `AppServiceProvider`:

```php
Gate::policy(Producto::class, ProductoPolicy::class);
```

### 3. Middleware en rutas

```php
Route::middleware(['auth', 'verified', 'user.active'])->group(function () {
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::resource('productos', ProductoController::class);
    });
});
```

Y en el controlador:

```php
public function __construct()
{
    $this->authorizeResource(Producto::class, 'producto');
}
```

### 4. Directivas Blade

```blade
@can('crear productos')
    <a href="{{ route('admin.productos.create') }}">Nuevo producto</a>
@endcan
```

### 5. Módulos con regla propia

| Módulo | Regla | Dónde |
|---|---|---|
| `/admin/inventario` | permiso `ver inventario` (middleware `inventario.access`) | `EnsureInventarioAccess` |
| `/admin/caja` | permiso `ver caja` para entrar y `crear caja` para cerrar | `CierreCajaController` + `StoreCierreCajaRequest` |
| Alertas de stock | permiso `ver inventario` | `AlertaStockPolicy::viewAny` |
| Autorizar descuentos | permiso `autorizar descuentos` | `VentaController::autorizarDescuento` |
| Anular venta | permiso `cancelar ventas` | `VentaController::anular` + `@can` |
| Exportar reportes a Excel | permiso `exportar reportes` | ruta `admin.reportes.excel` |

**Admin sigue viendo todos los cierres y solo cierra su propio turno el resto**
(regla 6.1.9). La diferencia Admin/Cajero se resuelve por rol, no por permiso,
porque no existe un permiso "ver todos los cierres".

Los accesos denegados al inventario quedan auditados en `logs_auditoria` como
`acceso_denegado_inventario`, con la ruta intentada y la IP (los permitidos no
generan log). Un usuario autenticado sin rol alguno es cortado por
`user.has.role` con auditoría `acceso_denegado_sin_rol`.

---

## 👤 Usuarios demo

| Rol | Email | Password |
|---|---|---|
| 👑 Admin | `admin@pixelstore.com` | `password` |
| 💼 Vendedor | `vendedor@pixelstore.com` | `password` |
| 📦 Inventario | `inventario@pixelstore.com` | `password` |
| 💰 Cajero | `cajero@pixelstore.com` | `password` |

---

## 🧪 Tests

El archivo `tests/Feature/RoleAccessTest.php` verifica la matriz:

```bash
php artisan test --filter=RoleAccessTest
```

**Tests actuales**:
- ✅ admin puede acceder al dashboard
- ✅ vendedor puede acceder al dashboard
- ✅ usuario desactivado no puede acceder
- ✅ admin tiene rol asignado
- ✅ vendedor no tiene rol admin

Además, la administración de usuarios y roles está cubierta por:

| Archivo | Casos | Qué verifica |
|---|:-:|---|
| `UserManagementTest` | 13 | CRUD de usuarios, roles múltiples, bloqueo sin rol |
| `UserPolicyTest` | 6 | Reglas de `UserPolicy` (auto-eliminación, último Admin) |
| `UserObserverTest` | 9 | Auditoría `created`/`updated`/`deleted` |
| `UserHistorialTest` | 3 | Historial de auditoría por usuario |
| `StoreUserRequestTest` / `UpdateUserRequestTest` | 6 + 6 | Validación de formularios |
| `AuditoriaLoginTest` | 4 | Login, logout e intentos fallidos en `logs_auditoria` |
| `CierreCajaControllerTest` | 8 | Caja: Admin y Cajero sí, Vendedor no |

### Verificar la matriz contra la BD

```bash
php artisan tinker --execute="foreach (Spatie\Permission\Models\Role::with('permissions')->orderBy('name')->get() as \$r) { echo \$r->name . ' (' . \$r->permissions->count() . ')' . PHP_EOL; }"
```

Resultado esperado: Admin 50, Vendedor 14, Cajero 7, Inventario 20.

---

## 🔧 Cómo agregar un nuevo permiso

1. **Definir en `RoleSeeder`**:

```php
$permisos = [
    // ... permisos existentes
    'ver sucursales', 'crear sucursales',
];
```

2. **Asignar a roles**:

```php
$admin->syncPermissions(Permission::all());  // Admin ya lo tiene
$inventario->syncPermissions([
    'ver sucursales', 'crear sucursales',
]);
```

3. **Aplicar en Policy**:

```php
public function viewAny(User $user): bool
{
    return $user->can('ver sucursales');
}
```

4. **Aplicar en vistas**:

```blade
@can('ver sucursales')
    <x-nav-link ...>Sucursales</x-nav-link>
@endcan
```

5. **Correr seeder**:

```bash
php artisan db:seed --class=RoleSeeder
```

El seeder borra los permisos que ya no estén en la lista y vuelve a sincronizar
los roles, así que es idempotente y deja la base igual a la doc.

---

## ➡️ Siguiente paso

- [05 — Sprint 1](05-sprint-01.md) para ver qué se implementó
- [07 — Testing](07-testing.md) para ver cómo testear permisos
