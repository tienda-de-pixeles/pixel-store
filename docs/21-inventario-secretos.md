# 21 — Inventario de secretos y rotación de claves (T37)

**Fecha**: 2026-12-05
**Dueño**: Einar (Ops — HU-S3-09)
**Alcance**: qué credenciales usa el sistema, dónde viven, quién las rota y cómo.
**Regla del proyecto**: ninguna clave real vive en el repositorio. Solo
`.env.example` (plantilla sin valores) está versionado.

---

## 1. Dónde vive cada secreto

| Entorno | Archivo | ¿Versionado? | Uso |
|---|---|---|---|
| Local (dev) | `.env` | No (`.gitignore`) | Base `pixel_store`, correo en `log`, pagos simulados |
| Tests | *no hay archivo*: `phpunit.xml` fija `DB_*` y `MAIL_MAILER=array` | **Sí** (contiene la clave de la base de tests) | Suite de PHPUnit sobre `pixel_store_test` |
| Producción | `.env` del servidor (permiso `640`, dueño `pixelstore`) | No | Todo lo real |

`phpunit.xml` usa una base descartable (`pixel_store_test`), pero la contraseña
está escrita en el XML. **Riesgo aceptado y documentado**: esa base solo existe
en máquinas de desarrollo y no contiene datos de clientes. Si el servidor llega
a correr tests, hay que mover esas variables a `.env.testing` (ver §4).

Desde T37, `.gitignore` cubre `.env.testing` y `.env.*.local` para que un archivo
de test con credenciales reales no entre por accidente.

## 2. Inventario

| Secreto / variable | Qué protege | Secreto real | Rotación |
|---|---|---|---|
| `APP_KEY` | Cifrado de sesión y cookies | Sí | Cada instalación nueva (`key:generate`); al rotar se invalidan las sesiones |
| `DB_PASSWORD` | Acceso a PostgreSQL | Sí | 180 días o ante salida de una persona con acceso |
| `PAGOSYA_API_KEY` (sandbox) | Crear checkouts de prueba (`sk_test_…`) | Sí | Del proveedor; inmediata si se filtró |
| `PAGOSYA_API_KEY` (producción) | Crear checkouts y consultar estado (`pk_live_…`) | Sí, cuando exista | Del proveedor; inmediata si se filtró |
| `PAGOSYA_WEBHOOK_SECRET` | Firma HMAC del webhook | Sí | Igual que la API key; **debe rotarse junto con la API key** |
| `RESEND_API_KEY` | Envío de correos por la API de Resend | Sí | 365 días o ante sospecha; revocar en el panel de Resend |
| `SIN_API_KEY` | Facturación electrónica (sin proveedor aún) | Sí, cuando exista | Al contratar el SIN |
| `WHATSAPP_TOKEN` | Envío por WhatsApp (fuera de alcance) | Sí, cuando se active | Según Meta |
| `MAIL_PEDIDOS_DESTINATARIO` | Buzón interno de pedidos | No es secreto | Se cambia desde el `.env` del servidor |

Variables **no secretas** que también viven en `.env`: `APP_URL`,
`APP_TIMEZONE`, `APP_CURRENCY`, `PUNTOS_*`, `COTIZACION_VALIDEZ_DIAS`,
`BACKUP_*`, `PAGOS_MODO`, `PAGOS_PROVEEDOR`, `PAGOSYA_AMBIENTE`, `SIN_NIT`,
`SIN_RAZON_SOCIAL`, `WHATSAPP_ENABLED`.

### 2.1 · Una sola variable, dos formatos

`PAGOSYA_API_KEY` no es una clave única: el proveedor emite una por ambiente y
cada una abre funciones distintas. La misma variable guarda la que corresponda al
ambiente configurado en `PAGOSYA_AMBIENTE`.

| Ambiente | Formato | Endpoint de creación | ¿Consulta estado? |
|---|---|---|---|
| `sandbox` | `sk_test_…` | `POST …/sandbox-create-checkout` | **No**: el endpoint de estado, que es solo de producción, responde `401` |
| `produccion` | `pk_live_…` | `POST …/create-external-checkout` | **Sí**: `GET …/get-checkout-status` y el `status_url` del checkout, siempre desde el backend |

**Las dos no se mezclan.** El proveedor lo confirmó por escrito el 2026-12-09
(`docs/19` §7.3):

- Una `sk_test_…` crea checkouts ficticios y no habilita la consulta de estado.
- Una `pk_live_…` no puede consultar un `checkout_id` creado en el sandbox: para
  el endpoint, ese identificador no existe.
- La aprobación del sandbox **no** emite la clave de producción. Son trámites
  distintos.
- Un `400 Invalid checkout_id` no dice nada sobre la clave: el endpoint valida el
  formato del identificador antes de autenticar.

Por eso `PAGOSYA_AMBIENTE` y el formato de la clave tienen que coincidir. Si se
cruzan, el checkout falla con `401` y el usuario ve el mensaje genérico de
pasarela. Al rotar, cambiar **las dos** (`PAGOSYA_API_KEY` y
`PAGOSYA_WEBHOOK_SECRET`), no una sola.

### 2.2 · Estado del alta de la cuenta (2026-12-09)

Según la respuesta del proveedor, en la cuenta vinculada al correo de la
solicitud faltan:

- [ ] Habilitar una modalidad **Checkout**.
- [ ] **Validación bancaria**.
- [ ] Emitir la **API key de producción** (`pk_live_…`).
- [ ] Configurar el **webhook** de Checkout.
- [ ] Coordinar la prueba controlada de **Bs 0,10 o Bs 1** (QR, pago, consulta de
  estado y evento firmado).

Mientras falte cualquiera de los cuatro primeros, la configuración válida es
`PAGOS_MODO=simulado` con `PAGOSYA_AMBIENTE=sandbox` y una clave `sk_test_…`. No
hay fecha para el cobro real.

## 3. Procedimiento de rotación (sin tiempo muerto)

1. Generar el valor nuevo en el panel del proveedor (o `openssl rand -hex 32`
   para secretos propios).
2. Escribirlo en el `.env` del servidor **sin pasarlo por chat, commit ni log**.
   En el servidor: editar con el usuario `pixelstore`, no con `root`.
3. `php artisan config:clear && php artisan config:cache`.
4. `php artisan queue:restart` para que los workers tomen la configuración nueva.
5. Verificar el flujo afectado:
   - DB: `php artisan migrate:status` y abrir el panel.
   - Pagos: crear un checkout de prueba en sandbox y confirmar que el webhook
     firmado se acepta (`pago_eventos` con una fila nueva).
   - Correo: `php artisan tinker` → enviar un `Mail::raw` a una casilla propia y
     confirmar que Resend lo marca como entregado en su panel.
6. Revocar el valor anterior en el proveedor.
7. Anotar fecha y responsable en el registro de cambios de este documento.

Si un secreto se filtró (commit, captura, log), el orden cambia: **revocar
primero**, rotar después, y revisar `logs_auditoria`/`pago_eventos` del período
expuesto.

## 4. `.env.testing`

No existe hoy. Se crea solo si los tests corren fuera de una máquina de
desarrollo, con:

```env
APP_ENV=testing
DB_CONNECTION=pgsql
DB_DATABASE=pixel_store_test
DB_USERNAME=<usuario de test>
DB_PASSWORD=<clave de test, distinta de producción>
MAIL_MAILER=array
QUEUE_CONNECTION=sync
PAGOS_MODO=simulado
```

Al crearlo, quitar los `<env name="DB_*">` de `phpunit.xml` para que la clave
deje de estar en el repositorio.

## 5. Pendientes

- [ ] Mover `DB_PASSWORD` de `phpunit.xml` a `.env.testing` y sacarla del XML.
- [ ] Definir la cadencia de rotación con el dueño (hoy es una propuesta).
- [ ] Rotar `PAGOSYA_*` cuando el proveedor habilite producción (G9): pasar a una
  `pk_live_…` y a su `PAGOSYA_WEBHOOK_SECRET` de producción a la vez.
