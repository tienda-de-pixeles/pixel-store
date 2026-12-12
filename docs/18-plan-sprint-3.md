# 18 — Plan de cierre del Sprint 3 (T41–T49)

**Fecha**: 2026-11-26
**Base**: `Doc requerimientos/Backlog Sprint 3.xlsx` (HU-S3-01…09, T01–T40)
**Cronograma**: `Doc requerimientos/Cronograma Sprint 3.xlsx` (G9–G16)
**Estado**: planificación cerrada · **sin cambios de código**
**Corte de avance**: 2026-12-12 · 30 de 37 tareas cerradas · 65 de 84 h

---

## 0. Estado real al 2026-12-12

Este documento es el plan; el avance vive en `Backlog Sprint 3.xlsx` (hoja 2,
columna Estado) y `Cronograma Sprint 3.xlsx` (hoja 3, columna Completadas). Al
2026-12-12 el corte es:

| Concepto | Tareas | Horas |
|---|---:|---:|
| Cerradas («Completada») | 30 | 65 |
| Pendientes por dependencia externa | 2 (T01, T40) | 4 |
| En curso o pendientes | 5 (T02–T04, T28, T31) | 15 |
| **Total** | **37** | **84** |

El 2026-12-12 el dueño retiró del alcance **HU-S3-05** (retiro o delivery y costo
de envío) y **HU-S3-08** (cupones), con sus tareas T18–T23, T33–T36, T45 y T46:
son 2 historias, 13 puntos, 12 tareas y 24 h menos. El código ya mergeado sigue
en `main` sin mantenimiento; borrarlo, si se decide, va en un cambio aparte.

- **T01** (Jose) es la única dependencia de G9–G10: falta la cotización escrita y
  el contrato del proveedor de cobro. Por eso T02, T03 y T04 siguen «En progreso»
  aunque su código esté escrito: su criterio incluye la homologación real.
  El 2026-12-09 el proveedor confirmó por escrito que la consulta de estado solo
  funciona en producción con clave `pk_live_…` y que la cuenta aún no está
  habilitada (`docs/19` §7.3). El bloqueo es del alta, no del código.
- **T40** (Einar) es la única dependencia de G16: exige una compra real de
  Bs 0,10–1 en producción, el cierre de caja y el acta firmada; no hay servidor
  de producción todavía.
- De SEO y medición quedan **T28** (validación en Rich Results) y **T31** (alta en
  Search Console): ambas necesitan cuentas o URLs publicadas, no código.
- Los estados de los gates G9–G16 no se modificaron: siguen como los dejó la
  planificación.

---

## 1. Por qué existe este documento

La auditoría del backlog del 2026-11-26 encontró nueve huecos entre lo que las
historias prometen y lo que las tareas T01–T40 cubren. Este documento los
convierte en tareas verificables (T41–T49), define el cronograma que faltaba y
fija el **cut-off de G9**.

No se agregaron historias ni puntos en su momento: las 9 HU y sus 55 puntos
siguieron igual. Se agregaron **30 horas** de trabajo de cierre (78 → 108 h),
repartidas en 9 tareas (40 → 49). Tras el retiro del 2026-12-12 quedan
**7 historias, 42 puntos, 37 tareas y 84 h**.

| ID | Cierra el hueco | Capa | Horas | Dueño | Día | Depende de | Gate |
|---|---|---|---:|---|---|---|---|
| T41 | Cronograma y gates G9–G16 + cut-off de G9 | Ops | 2 | Einar | D1 | — | G9–G16 |
| T42 | Subida de comprobante por token (ruta, FormRequest, disco privado, vista, test) | HTTP + Vista + Test | 5 | Alvaro | D3 | T06 | G11 |
| T43 | Disparadores de correo + rechazo + recordatorio único + destinatario interno | Servicio + DB | 5 | Brandon | D4–D5 | T10, T11, T07 | G12 |
| T44 | Webhook: CSRF, cuerpo crudo, firma, `pago_eventos` único y tests | HTTP + DB + Test | 3 | Jose | D2–D3 | T02, T04 | G10 |
| T47 | Unificar `Pago` en `pagarPedidoWeb` y fecha contable del cierre | Servicio + Test | 3 | Alvaro | D4 | T07, T20 | G14 |
| T48 | Alinear permisos/policy de pedidos + test 403 aprobar/rechazar | Policy + Test | 2 | Jose | D4 | T08 | G11 |
| T49 | Extender `docs/08` (cola, scheduler, monitoreo, SSL, backups) + decisión fiscal/legal | Ops | 2 | Einar | D5–D6 | T38, T39 | G16 |

**Total agregado**: 7 tareas · 22 h · 84 h acumuladas.

---

## 2. Tareas

### T41 — Cronograma Sprint 3 y gates G9–G16

**Objetivo**: que cada gate tenga criterio, día, responsable y dependencia, y que
G9 tenga un cut-off explícito.

**Archivos**:
- `Doc requerimientos/Cronograma Sprint 3.xlsx` (nuevo)
- `docs/18-plan-sprint-3.md` (este documento)

**Criterios de aceptación**:
- [ ] La hoja de gates define G9–G16 con criterio verificable, día, responsable y dependencia.
- [ ] G9 tiene cut-off: **fin de D1**. Si no hay proveedor habilitado para Bolivia, se activa el plan B (HU-S3-02) y HU-S3-01 no se codifica.
- [ ] La hoja día por día cruza D1–D7 con tareas, gates y responsables.
- [ ] La carga suma 37 tareas / 84 h y coincide con el backlog.

**Nota**: el Cronograma Sprint 2 solo define G0–G8. Este archivo es el que faltaba;
no se modifica el cronograma anterior.

---

### T42 — Subida de comprobante por token

**Objetivo**: cumplir el primer criterio de HU-S3-02 (“el comprador puede subir
una imagen o PDF del comprobante desde el estado del pedido”), que T06–T08 no
cubren.

**Archivos**:
- `routes/web.php` (GET/POST `/pedido/{venta}/comprobante/{token}`)
- `app/Http/Controllers/ComprobantePagoController.php` (nuevo)
- `app/Http/Requests/ComprobantePagoRequest.php` (nuevo)
- `app/Models/ComprobantePago.php` (creado en T06)
- `resources/views/catalogo/comprobante-pago.blade.php` (nuevo)
- `config/filesystems.php` (disco `comprobantes`, local y privado)
- `tests/Feature/ComprobantePagoTest.php` (nuevo)

**Criterios**:
- [ ] La ruta valida el token de 48 caracteres con `hash_equals`; sin token válido responde 404.
- [ ] Acepta JPG/PNG/PDF hasta 5 MB; rechaza el resto con mensaje en español.
- [ ] Guarda en disco privado (nunca en `public/`); el panel lo sirve con URL firmada o descarga autenticada.
- [ ] Un pedido `Pagado`/`Cancelada` no admite una subida nueva.
- [ ] Test: subida válida, archivo inválido, token inválido, pedido no pendiente.

**Decisión**: el comprobante pertenece a la venta, no al cliente; se guarda con
`venta_id`, `path`, `estado`, `aprobado_por`, `motivo_rechazo`, `created_at`.

---

### T43 — Disparadores de correo y posventa

**Objetivo**: los cuatro correos de HU-S3-03 existen como clases (T10) pero no
se envían desde ningún flujo. Además falta el rechazo de HU-S3-02 y la marca
para no repetir el recordatorio.

**Archivos**:
- `app/Mail/PagoRechazado.php` (nuevo)
- `app/Http/Controllers/CheckoutController.php` (aviso interno de pedido nuevo)
- `app/Services/ConciliacionService.php` (aprobado/rechazado)
- `app/Http/Controllers/PedidoPublicoController.php` y `Admin/PedidoWebController.php` (cancelado)
- `app/Console/Commands/ExpirarPedidosWeb.php` (cancelado por vencimiento)
- `database/migrations/*_add_recordatorio_enviado_en_to_ventas.php` (nuevo)
- `config/mail.php` (destinatario interno configurable)
- `tests/Feature/PedidoNotificacionesTest.php` (T13, ampliado)

**Criterios**:
- [ ] Se envían 5 correos: pago aprobado, pago rechazado, pedido cancelado, pedido por vencer y aviso interno.
- [ ] El aviso interno sale al destinatario configurado, no a un email hardcodeado.
- [ ] El recordatorio sale 6 h antes del vencimiento y `recordatorio_enviado_en` evita duplicados.
- [ ] La cancelación por panel, por el comprador y por `pedidos:expirar` dispara el mismo correo.
- [ ] Un fallo de correo se reporta y no revierte la transición de la venta.
- [ ] Tests con `Mail::fake()` por cada disparador y por el “no se repite”.

**Nota**: `ExpirarPedidosWeb` ya existe y corre cada hora; no se duplica el comando,
se engancha la notificación.

---

### T44 — Endurecer el webhook de cobro

**Objetivo**: que un POST del proveedor pueda entrar y que la idempotencia sea
real, no solo una intención en la tarea T04.

**Archivos**:
- `bootstrap/app.php` (`validateCsrfTokens(except: ['webhooks/*'])`)
- `app/Http/Controllers/CobroController.php`
- `app/Models/PagoEvento.php`
- `database/migrations/*_create_pago_eventos_table.php` (creado en T02)
- `tests/Feature/CobroWebhookTest.php` (nuevo)

**Criterios**:
- [ ] La ruta del webhook no pasa por CSRF y lee el cuerpo crudo (`getContent()`), no el payload parseado.
- [ ] Verifica la firma del proveedor; firma inválida → 401 y no toca datos.
- [ ] `pago_eventos` tiene único `(proveedor, evento_id)`; un evento repetido devuelve 200 sin duplicar pago ni ingreso.
- [ ] Evento válido con monto distinto al pedido no marca Pagado: queda para revisión.
- [ ] Pago que llega después de la expiración no revive el pedido; se registra para conciliación manual.
- [ ] Tests: firma inválida, evento duplicado, evento válido, pago tardío.

---

### T47 — Unificar `Pago` en `pagarPedidoWeb` y fecha contable

**Objetivo**: cerrar la herencia más peligrosa. Hoy `pagarPedidoWeb()` crea
`Ingreso` pero **no** `Pago`; el cierre de caja suma `pagos` y un pedido cobrado
desde el panel no aparece. Solo el controlador de simulación crea el `Pago` a mano.

**Archivos**:
- `app/Services/VentaService.php` (`pagarPedidoWeb`)
- `app/Http/Controllers/PagoPedidoController.php` (quitar el `Pago::firstOrCreate` manual)
- `app/Services/CierreCajaService.php` (fecha contable)
- `tests/Feature/CierreCajaWebTest.php` (nuevo)

**Criterios**:
- [ ] `pagarPedidoWeb()` crea `Pago` con `monto = total`, método correcto (`Transferencia`, `QR`, `Efectivo`) y referencia del proveedor si existe.
- [ ] Un pedido cobrado desde el panel aparece en el cierre del día con su método.
- [ ] No se puede crear un segundo `Pago` para la misma venta por doble clic.
- [ ] El cierre usa la **fecha del pago** (`pagos.created_at`) para caja, no la fecha de creación del pedido; los reportes de ventas siguen usando `ventas.fecha`.
- [ ] Test: pedido creado ayer y cobrado hoy cae en el cierre de hoy; total coincide con pedido, comprobante y correo.

---

### T48 — Permisos y policy de pedidos

**Objetivo**: alinear los permisos que ya existen (`ver pedidos`, `confirmar pedidos`,
`cancelar pedidos`) con las rutas, que hoy usan `ver ventas`, `editar ventas` y
`cancelar ventas`. El Vendedor tiene `confirmar pedidos` pero no `editar ventas`,
así que hoy no puede aprobar.

**Archivos**:
- `database/seeders/RoleSeeder.php`
- `app/Policies/VentaPolicy.php` o `PedidoWebPolicy.php` (según el recurso)
- `app/Http/Controllers/Admin/PedidoWebController.php`
- `resources/views/admin/pedidos-web/show.blade.php` (`@can`)
- `tests/Feature/PedidoWebPermisosTest.php` (nuevo)

**Criterios**:
- [ ] Ver bandeja = `ver pedidos`; aprobar/rechazar = `confirmar pedidos`; cancelar = `cancelar pedidos`.
- [ ] Admin conserva todo; Vendedor puede confirmar y cancelar si el dueño lo autoriza; Cajero e Inventario reciben 403.
- [ ] Los botones del panel se ocultan con `@can` y las rutas también lo verifican.
- [ ] Test: 200/403 por rol, aprobar y rechazar, cancelar.

**Decisión pendiente**: si el Vendedor debe poder cancelar pedidos web o solo el
Admin. Se documenta en la matriz de `docs/04`.

---

### T49 — Runbook de salida y decisión fiscal/legal

**Objetivo**: que la salida a producción no dependa de una checklist incompleta
y que la facturación simulada sea una decisión explícita, no un olvido.

**Archivos**:
- `docs/08-despliegue.md` (extender, no duplicar)
- `docs/17-alcance-externo.md` (decisión fiscal/legal)
- `Doc requerimientos/Checklist salida Sprint 3.md`

**Criterios**:
- [ ] `docs/08` cubre cola (`queue:work` + supervisor), scheduler, SSL/renovación, backups y restore probado, monitoreo (Sentry/Uptime), logrotate, firewall y `APP_DEBUG=false`.
- [ ] La checklist de salida referencia `docs/08`, no crea un runbook paralelo.
- [ ] `PAGOS_MODO` es coherente con G9: `produccion` si hay pasarela; `simulado`/deshabilitado si se usa transferencia con comprobante.
- [ ] Hay un acta firmada que decide si se sale con facturación SIN simulada o se posterga la salida hasta tener proveedor fiscal.
- [ ] Se documentan términos, privacidad y política de devoluciones del checkout.

---

## 3. Cronograma G9–G16

| Gate | Hito | Día | Criterio de aceptación | Responsable | Depende de | Cut-off / plan B |
|---|---|---|---|---|---|---|
| **G9** | Proveedor de cobro decidido | D1 | Documento con proveedor habilitado para Bolivia, comisión, plazo y comprobante; o acta que activa el plan B | Jose | — | **Fin de D1**. Sin decisión: plan B (HU-S3-02) y HU-S3-01 no se codifica |
| G10 | Cobro y webhook idempotente | D2 | Cobro creado en sandbox (QR ficticio) y T44 en verde con firma HMAC y evento duplicado sin doble pago; `status_url` y callback real se homologan en producción con Bs 0,10 | Jose | G9 | Si G9 fue plan B, G10 se reemplaza por el criterio de conciliación |
| G11 | Conciliación de comprobante | D4 | Subida por token, aprobar/rechazar con auditoría, doble aprobación rechazada, 403, correo de rechazo | Jose | G9 | — |
| G12 | Correos de posventa | D5 | 5 correos disparados, recordatorio único 6 h antes, fallo de correo no rompe el flujo | Brandon | G11 | — |
| G13 | Recuperación del pedido | D4 | `/mi-pedido` con token, detalle, cancelación con reingreso, 404/throttle | Alvaro | G11 | — |
| G14 | Conversión: caja y pago único | D5 | Pago unificado con método y referencia; un pedido cobrado desde el panel entra en el cierre del día; el total cuadra en pedido/correo/comprobante/cierre; T47 en verde | Alvaro | G13 | — |
| G15 | SEO y medición | D5 | og:image, BreadcrumbList válido, sitemap con categorías, Search Console, purchase único, utm persistidos | Franco | G14 | — |
| G16 | Salida a producción | D7 | Checklist `docs/08`, secretos rotados, SMTP real, `PAGOS_MODO` coherente, compra real E2E, decisión fiscal/legal y acta | Einar | G12, G14, G15 | Sin acta no se publica; se posterga la salida, no se recorta |

**Regla de G9**: el cut-off es deliberadamente duro. Si al cierre de D1 no hay
proveedor con cuenta habilitada, comisión y comprobante documentados, el sprint
cambia a “transferencia + comprobante aprobado” y HU-S3-01 queda fuera. No se
improvisa una integración con Stripe, que no abre cuentas de comercio en Bolivia.

---

## 4. Carga actualizada

| Dev | Tareas | Horas | h/día (7 días) | Historias |
|---|---:|---:|---:|---|
| Alvaro | 6 | 14 | 2,0 | HU-S3-02, HU-S3-04 |
| Jose | 11 | 33 | 4,7 | HU-S3-01, HU-S3-02 |
| Brandon | 5 | 13 | 1,9 | HU-S3-03 |
| Einar | 6 | 12 | 1,7 | HU-S3-09 |
| Franco | 9 | 12 | 1,7 | HU-S3-06, HU-S3-07 |
| **Total** | **37** | **84** | **2,4** | 7 HU |

Capacidad: 5 devs × 7 días × 8 h = **280 h**; uso **30 %**. Jose sigue en el
camino crítico (cobro + conciliación + webhook + permisos).

---

## 5. Decisiones que deben cerrarse antes de D1

1. **G9**: proveedor de cobro o plan B. Sin esto no arranca T03/T04.
2. **Destinatario interno** del aviso de pedido nuevo (T43).
3. **Proveedor de analítica** y consentimiento de cookies (HU-S3-07).
4. **Facturación fiscal**: salir con SIN simulado o postergar la salida (T49).
5. **Permiso de cancelación** para el Vendedor (T48).

Los borradores para cerrarlas están en `docs/19-decision-cobro-sprint-3.md`
(opciones de cobro para G9) y `docs/20-plantilla-decisiones-d1.md` (acta de las
cinco decisiones con responsable y fecha).

---

## 6. Riesgos que el plan deja visibles

- **Pago tardío**: si el webhook llega después de `pedidos:expirar`, el pedido ya
  está cancelado. T44 lo deja para conciliación manual; no se revive solo.
- **Fecha contable**: hoy el cierre usa `ventas.fecha`; un pedido creado ayer y
  cobrado hoy cae en el día equivocado. T47 lo corrige con `pagos.created_at`.
- **Facturación**: una venta web real sin SIN válido es un riesgo fiscal; queda
  como decisión de G16, no como detalle de implementación.

---

## 7. Fuera de alcance (sin cambios)

- WhatsApp saliente (requiere Business + plantillas).
- Entrega con costo de envío y cupones: retirados del Sprint 3 el 2026-12-12
  (HU-S3-05 y HU-S3-08). El código queda en `main`; no hay trabajo planificado.
- SIN real y PDF fiscal (bloqueados por proveedor).
- Multi-sucursal y API pública (Fase 6).
- Burndown histórico: no hay horas reales registradas (`docs/17`).

---

## 8. Trazabilidad

- Backlog: `Doc requerimientos/Backlog Sprint 3.xlsx`, hojas 2 (T41–T49), 3 y 4.
- Cronograma: `Doc requerimientos/Cronograma Sprint 3.xlsx`, hojas 1 (gates),
  2 (día por día), 3 (carga).
- Deuda y alcance: `TECH_DEBT.md`, `docs/13-sprint-3.md`, `docs/17-alcance-externo.md`.
- Reglas de implementación: `skills/hu-development.md`, `skills/crud-module.md`,
  `skills/frontend-design.md`, `skills/frontend-storefront.md`.
