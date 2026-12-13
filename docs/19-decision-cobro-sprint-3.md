# 19 — Decisión de cobro del Sprint 3 (G9)

**Estado**: definición completada · **Gate**: G9 · **Cut-off**: cierre de D1, 18:00
**Responsable**: Jose · **Aprueba**: dueño del negocio
**Fecha de investigación**: 2026-11-26 · **Sin cambios de código**
**Revisado**: 2026-12-13 · Tras el retiro de HU-S3-05/HU-S3-08 el Sprint 3 va
**30 de 37 tareas cerradas y 65 de 84 h**; G9 sigue **condicional**. Al pedido de
cotización escrita y contrato (T01) se suma la habilitación de la cuenta en
producción: el proveedor respondió el 2026-12-09 que la consulta de estado solo
funciona con clave `pk_live_…` (§7.3).

---

## 1. Qué decide este documento

Qué medio de cobro usa la tienda para los pedidos web del Sprint 3, con
**comisión, plazo de alta, plazo de abono y requisitos** verificables. La
decisión habilita o descarta HU-S3-01 (pago en línea) y fija el valor de
`PAGOS_MODO`.

No implementa nada: no hay migraciones, rutas, credenciales ni cambios de
`.env`. Solo decide y deja la evidencia que G9 exige.

**Regla del gate**: si al cierre de D1 no hay proveedor con cuenta habilitada,
comisión y comprobante documentados por escrito, se activa el plan B
(transferencia + comprobante, HU-S3-02) y HU-S3-01 no se codifica.

---

## 2. Restricciones que mandan

| Restricción | Consecuencia |
|---|---|
| La tienda vende **bienes físicos** con envío (HU-S3-05) | Descarta los merchant of record: Paddle y Lemon Squeezy prohíben productos físicos |
| Stripe **no abre cuentas** a empresas bolivianas | No se puede "resolver con Stripe" ni con un link de pago tipo Stripe |
| El checkout es propio (Laravel) y el pedido reserva stock al crearse | Se necesita confirmación por webhook o aprobación manual; un link externo rompe el flujo |
| Volumen bajo y ticket medio en bolivianos | Una comisión variable pesa más que una mensualidad fija solo por encima de cierto volumen |
| Facturación SIN todavía simulada | El cobro no puede prometer factura válida; eso es G16/T49 |

---

## 3. Opciones evaluadas

### A. QR Simple estático (app del banco / Red Enlace)

- **Comisión**: 0 % para comercio y cliente.
- **Alta**: la entrega el banco al afiliar la cuenta; no hay plazo publicado, depende de cada entidad.
- **Abono**: inmediato en la cuenta del comercio.
- **Requisitos**: cuenta bancaria y afiliación; para cuenta empresarial, NIT y documentación del titular.
- **Integración**: ninguna. El comprador escanea, paga y sube el comprobante; el panel aprueba (T42/T11).
- **Riesgo**: validación manual, comprobantes falsos o duplicados, y nadie concilia si el equipo se descuida.
- **Encaje**: es el plan B "mejorado". No habilita HU-S3-01, pero deja la tienda cobrando el día 1.

### B. PagosYa Checkout Web (QR dinámico + API)

- **Comisión**: 0 % por venta QR; plan fijo **desde Bs 249/mes**.
- **Límite del plan**: hasta **Bs 150.000** de ventas mensuales.
- **Alta**: sandbox disponible; la cuenta se valida antes de pasar a producción (plazo no publicado, confirmar por escrito).
- **Abono**: directo a la cuenta bancaria, sin intermediario.
- **Requisitos**: cuenta en una entidad aliada (Banco Económico, BNB, Red Enlace); **no exige NIT** para persona natural.
- **Integración**: API, webhooks, dashboard y sandbox; encaja con T03/T04/T44.
- **Riesgo**: proveedor joven; hay que confirmar permanencia, SLA y qué pasa si cambia el plan.
- **Encaje**: es la única opción con comisión 0 % **y** confirmación automática.

### C. Libélula (pasarela multicanal)

- **Comisión**: **2,5 %** por pago recibido; sin costo de afiliación ni mensualidad.
- **Alta**: **24 h** desde que se entrega la documentación completa.
- **Abono**: 24–48 h según la fuente del proveedor.
- **Requisitos** (persona jurídica): escritura de constitución, poder del representante, CI, registro de comercio, **NIT**, cuenta bancaria, formulario ATC y contrato firmado. Unipersonal: CI, registro de comercio, NIT y cuenta.
- **Integración**: API REST, plugins y checkout alojado; acepta tarjetas, QR Simple y Tigo Money.
- **Riesgo**: 2,5 % sobre todo lo cobado, incluidas ventas de bajo margen.
- **Encaje**: la opción madura si el negocio tiene NIT y quiere tarjetas además de QR.

### D. PagosNet

- **Comisión**: **3 %–3,5 %** en tarjetas, según volumen.
- **Alta**: proceso de habilitación largo; conviene iniciarlo con semanas de anticipación.
- **Abono**: variable según banco asociado.
- **Requisitos**: empresa constituida con NIT; costo de integración de API alrededor de **Bs 1.800** por única vez.
- **Integración**: API y conectores para WooCommerce, Magento, PrestaShop y Odoo; también puntos de recaudación en efectivo.
- **Encaje**: descartable para este sprint por plazo de alta y costo fijo de integración.

### E. Transferencia bancaria + comprobante (plan B)

- **Comisión**: 0 % de pasarela; solo la comisión bancaria normal de la transferencia.
- **Alta**: inmediata; solo hay que publicar los datos de la cuenta.
- **Abono**: mismo día o siguiente, según banco y horario.
- **Requisitos**: cuenta a nombre del negocio y una persona que revise la bandeja.
- **Integración**: T42 (subida por token) + T11 (aprobar/rechazar) + T43 (correos).
- **Riesgo**: 5–15 minutos por pedido entre revisar, conciliar y responder; comprobante adulterado; pedido pagado y expirado a la vez.
- **Encaje**: es el default si G9 no se cierra. La industria lo considera manejable hasta ~80 pedidos/mes con una sola persona controlando los cobros.

### F. Merchant of record (Paddle, Lemon Squeezy, Gumroad)

- **Comisión**: Paddle ~5 % + USD 0,50; Gumroad **10 % + USD 0,50** más procesamiento; Lemon Squeezy está **cerrado a nuevos vendedores**.
- **Pago al vendedor**: Paddle paga **una vez al mes** (corte el día 1, envío antes del 15, mínimo USD 100, por transferencia o Payoneer); Gumroad permite depósito en bolivianos con mínimo **Bs 200**.
- **Requisitos**: alta como vendedor; Bolivia figura entre los países aceptados por Paddle, Lemon Squeezy y Gumroad.
- **Problema decisivo**: **Paddle y Lemon Squeezy prohíben productos físicos**. Gumroad los admite con matices, pero su checkout reemplaza el carrito, el envío y la facturación propios.
- **Encaje**: no sirve para esta tienda. Queda documentado para no volver a evaluarlo.

### G. Descartadas

- **Stripe**: no opera con empresas constituidas en Bolivia.
- **Cripto/USDT**: sin respaldo contable ni factura; agrega riesgo cambiario y de cumplimiento sin resolver nada.

---

## 4. Comparación

| Opción | Comisión | Costo fijo | Alta | Abono | ¿Confirma sola? | ¿Sirve aquí? |
|---|---|---|---|---|---|---|
| A. QR Simple estático | 0 % | 0 | Días, según banco | Inmediato | No | **Sí, plan B** |
| B. PagosYa | 0 % | Bs 249/mes | Sandbox **aprobado 2026-12-01**; producción a validar | Directo a cuenta | **Sí (webhook)** | **Sí, si el volumen lo justifica** |
| C. Libélula | 2,5 % | 0 | 24 h con docs | 24–48 h | Sí | **Sí, si hay NIT** |
| D. PagosNet | 3–3,5 % | Bs 1.800 una vez | Semanas | Variable | Sí | No en este sprint |
| E. Transferencia + comprobante | 0 % | 0 | Inmediata | Mismo día | No (manual) | **Sí, fallback** |
| F. Merchant of record | 5–10 % | 0 | Días/semanas | Mensual | Sí | **No: prohíbe físicos** |

**El número que decide entre B y C**

El punto de equilibrio es **Bs 249 ÷ 2,5 % = Bs 9.960 de venta web al mes**.

- Por debajo de ~Bs 10.000/mes, Libélula cuesta menos (comisión variable, sin fijo).
- Por encima, PagosYa cuesta menos (0 % y mensualidad fija).
- Con ticket medio de Bs 500, el cruce está en **~20 pedidos web al mes**.

---

## 5. Regla de decisión en tres preguntas

1. **¿Hay NIT y cuenta empresarial?**
   No → QR Simple + comprobante (A+E) o PagosYa (B, admite persona natural).
2. **¿La venta web estimada supera Bs 10.000/mes?**
   No → Libélula (C). Sí → PagosYa (B).
3. **¿Hacen falta tarjetas, no solo QR?**
   Sí → Libélula (C). Solo QR → A, B o E.

---

## 6. Decisión propuesta (2026-12-13)

| Campo | Valor |
|---|---|
| Proveedor elegido | **PagosYa** |
| Modalidad | **QR dinámico con webhook** |
| Comisión aceptada | 0 % + Bs 249 fijo/mes |
| Alta estimada | Días hábiles (sandbox ya integrada) |
| Abono estimado | Directo a cuenta bancaria |
| Requisitos entregados | Sandbox activa; firma webhook implementada |
| `PAGOS_MODO` resultante | `simulado` con `PAGOSYA_AMBIENTE=sandbox` |
| Plan B si falla la integración | Transferencia + comprobante (HU-S3-02) |
| Decide | Jose |
| Fecha y hora | 13/12/2026 · 18:00 |

**Recomendación por defecto**: si el negocio tiene NIT y no quiere costo fijo,
**Libélula**; si no tiene NIT o la venta web supera Bs 10.000/mes, **PagosYa**;
si ninguna se habilita antes del cut-off, **QR Simple + comprobante**. En los
tres casos la tienda cobra el día 1; lo que cambia es cuánta conciliación manual
absorbe el equipo.

---

## 7. Evidencia que cierra G9

Adjuntar al acta, sin excepción:

- [ ] **Cotización por escrita** del proveedor con comisión, costo fijo y plazo de abono (un precio de blog no cierra un gate).
- [ ] **Confirmación de alta o número de contrato**, con fecha.
- [x] **Credenciales de sandbox** o instructivo de integración. → **aprobado el 2026-12-01**; la clave vive en `.env`.
- [x] **Documentación de firma del webhook** y formato del evento. → **X-PagosYa-Signature**, HMAC-SHA256 hexadecimal del cuerpo crudo.

**Estado al 2026-12-01**: sandbox ✅, firma del webhook ✅. Faltan la cotización
por escrita y el alta/contrato → G9 queda **condicional**, no cerrado.

**Estado al 2026-12-06**: el sandbox sigue aprobado y la firma del webhook ya está
implementada en el código (T02–T04, T44); siguen faltando la cotización escrita y
el alta/contrato. G9 sigue **condicional** y T01 es, junto con T40 (G16), una de
las dos únicas tareas del sprint pendientes por dependencia externa.

**Estado al 2026-12-08**: la clave sandbox sigue vigente (crea checkouts con
`201`), pero `get-checkout-status` responde `401` a toda petición, incluida la de
un `checkout_id` recién emitido por el sandbox y la que va sin credenciales. La
consulta de estado queda sin homologar hasta que el proveedor aclare cómo se
autentica; reproducción y preguntas en **§7.2**.

**Estado al 2026-12-09**: el proveedor respondió por escrito (§7.3): la consulta
de estado es **solo de producción** y la cuenta todavía no está habilitada. G9
sigue **condicional**.
- [ ] Datos de la cuenta de abono y titular.
- [ ] Contacto de soporte y horario de atención.
- [ ] Fecha de la primera prueba de cobro real de bajo monto.

Si falta cualquiera de los tres primeros puntos, G9 **no se considera cerrado**
aunque el proveedor haya respondido por WhatsApp.

### 7.1 · Contrato técnico de PagosYa (leído el 2026-12-01)

| Dato | Valor |
|---|---|
| Autenticación | `Authorization: Bearer <API key>`; pruebas `sk_test_…`, producción `pk_live_…` |
| Checkout (producción) | `POST https://nbjwpakpimrqfocsxkda.supabase.co/functions/v1/create-external-checkout` |
| Checkout (sandbox) | `POST …/functions/v1/sandbox-create-checkout` — solo acepta `sk_test_…` |
| Cuerpo | `amount`, `currency` (BOB), `order_id` (≤120, `[A-Za-z0-9._-]`), `success_url`, `cancel_url`, `expiration_minutes` (máx. 5). **Sin `metadata`**: no está en el contrato y el endpoint puede rechazar el cuerpo |
| Respuesta útil | `checkout_id`, `checkout_url`, `status_url`, `status`, `expires_at`, `qr.data_url`, `qr.branded` |
| Estados | `pending` · `processing` · `completed` · `expired` · `failed` · `cancelled`; solo `completed` acredita |
| Webhook | `checkout.completed`, firma `X-PagosYa-Signature`; el secreto es **distinto** de la API key |
| Límite | 60 req/min por clave; `429` con `Retry-After` |
| Vigencia | Producción: máximo 5 min (`expires_at` manda). Sandbox: 5–1.440 min. `expires_at` se guarda en `pagos.expira_en` y se muestra junto al QR |
| Errores | `400` inválido · `401` clave · `402` comisión vencida · `409` `DUPLICATE_ORDER_ID` · `413` payload · `429` límite · `503` facturación |

**Límites del sandbox que afectan al cronograma**:

- El QR es ficticio y **no pagable**; no hay dinero ni comisión real.
- **No devuelve `checkout_url` ni `status_url`**: la consulta de estado no se
  puede probar ahí. Se homologa en producción con Bs 0,10 o Bs 1.
  Implementada el 2026-12-05 en `PagosYaService::consultarEstado()` según el
  contrato de la doc del proveedor: `GET …/get-checkout-status?checkout_id=<uuid>` con
  `Authorization: Bearer <API key>` (el `checkout_id` va como query param, no en el cuerpo). El identificador se guarda en `pagos.referencia` al crear el checkout; el retorno lo lee de ahí para consultar.
- **No envía webhooks**: T44 se valida con tests locales que firmen el cuerpo con el secreto, y el callback real se confirma en la prueba de bajo monto.
- Reusar un `order_id` devuelve **409 `DUPLICATE_ORDER_ID`**: los tests deben generar referencias únicas por corrida.

### 7.2 · Prueba del sandbox al 2026-12-08: la consulta de estado responde `401`

Sonda directa a las URLs de `config/pagos.php`, sin pasar por la aplicación:

| Prueba | Resultado |
|---|---|
| `POST …/sandbox-create-checkout` con la clave de `.env` | **201** `environment: "sandbox"`, `livemode: false`, `status: "pending"`, con `checkout_id`, `qr_code: PAGOSYA-SANDBOX:…:NON_PAYABLE` y `warning`. No incluye `checkout_url` ni `status_url`, como ya estaba documentado |
| El mismo `POST` con una clave inventada | **401** `{"error":"Invalid sandbox API key"}` |
| `GET …/get-checkout-status?checkout_id=<uuid recién creado>` con `Authorization: Bearer <clave válida>` | **401** `{"error":"Unauthorized"}` |
| El mismo `GET` con cabecera `apikey`, con `apikey` + `Bearer`, y **sin cabecera** | **401** `Unauthorized` en los tres casos |
| `GET` con un `checkout_id` que no es UUID | **400** `Invalid checkout_id` (valida el id antes de autenticar) |

**Estado al 2026-12-09**: el proveedor respondió por escrito a las cinco
preguntas (§7.3). La consulta de estado es **solo de producción** y la cuenta
todavía no está habilitada. G9 sigue **condicional**.

`checkout_id` de prueba emitido por el sandbox: `234a0fa5-c114-4c80-83f6-6dbe1d3375a1`
(`order_id` `probe-20261208081644-7082-real-777`, Bs 1, QR no pagable).

**Lectura**: la clave sandbox **sigue vigente** —con ella se crea el checkout—,
pero `get-checkout-status` rechaza toda petición: tanto la del `checkout_id` que
el propio sandbox acaba de emitir como la que no lleva credenciales. No es un
problema de `.env`, del formato del `checkout_id` ni de nuestra red: el endpoint
no acepta el esquema `Authorization: Bearer <API key>` que documenta el contrato
de §7.1.

**Consecuencia:** `PagosYaService::consultarEstado()` no se puede homologar en
sandbox. Si se la llama hoy contra el sandbox, cae en la rama `401` de
`mensajeEstadoFallido()` («La pasarela rechazó nuestras credenciales»). Por eso
**T02–T04 siguen «En progreso»**: es una dependencia del proveedor, no del
código. El cobro por webhook firmado no se ve afectado por esto.

### 7.3 · Respuesta del proveedor (2026-12-09): la consulta de estado es solo de producción

Consulta enviada el 2026-12-08 a `soporte@pagosya.com.bo` con las cinco preguntas,
el `checkout_id` y los `request_id`. La respuesta llegó el 2026-12-09 y contesta
punto por punto:

| Pregunta | Respuesta |
|---|---|
| Credencial | `Authorization: Bearer <API key de producción>`; en producción es `pk_live_…`. No hay JWT de panel y la cabecera `apikey` no la reemplaza |
| Ambientes | `sandbox-create-checkout` con `sk_test_…`; `create-external-checkout` y `get-checkout-status` con `pk_live_…`. La aprobación del sandbox **no** emite clave de producción |
| Endpoint | Desplegado y activo en `nbjwpakpimrqfocsxkda`, con `verify_jwt = false`; no falta que ellos activen nada |
| `status_url` | Es la vía prevista en producción: `GET` con `Bearer` desde el backend, nunca abierta en el navegador |
| Clave sandbox | Activa desde el 2026-12-01, sin vencimiento automático; sigue vigente mientras no se revoque |
| Cobro real | La cuenta todavía no tiene modalidad Checkout, validación bancaria, clave de producción ni webhook configurados: no hay fecha |

**La causa del `401` no era nuestro código.** `get-checkout-status` consulta
operaciones de **producción** y no admite checkouts creados en el sandbox. La
frase del contrato sobre «el mismo endpoint para sandbox y producción» no
corresponde a la implementación actual; el proveedor lo reconoce por escrito.

También aclara que el `400 Invalid checkout_id` sale porque el id se valida antes
de la credencial, así que no prueba nada sobre la clave.

**Consecuencia para T02–T04**: `PagosYaService::consultarEstado()` está correcta
y no se toca. Lo que no se puede es homologarla sin un cobro real: el sandbox no
devuelve `status_url` ni acepta la consulta. T03 y T04 quedan **bloqueadas por el
alta de la cuenta**, no por el código; T02 pasa de "falta la cotización escrita"
a "falta que la cuenta pase a producción".

**Pasos pendientes del lado del proveedor** (los enumera su respuesta):

1. Habilitar una modalidad Checkout en la cuenta del titular.
2. Validación bancaria.
3. Emitir la API key de producción (`pk_live_…`).
4. Configurar el webhook de Checkout.
5. Coordinar la prueba controlada de Bs 0,10 o Bs 1: creación del QR, pago,
   consulta de estado y recepción del evento firmado.

**Lo que cambia en `.env`**: hoy solo existe una clave de sandbox, así que la
configuración válida es `PAGOS_MODO=simulado` con `PAGOSYA_AMBIENTE=sandbox`. Al
llegar la `pk_live_…` se pasa a `produccion` en las dos variables.

**Lo que no cambia**: el webhook firmado sigue siendo la vía de confirmación; el
proveedor pide complementarlo con la consulta de estado y recuerda que el retorno
del navegador nunca acredita.

---

## 8. Consecuencias y puntos abiertos

- **Reembolsos**: ningún medio resuelve la devolución sola. Con QR y
  transferencia el reembolso es manual y debe registrarse para que el cierre de
  caja no descuadre; hoy no existe flujo.
- **Contracargos**: QR y transferencia no tienen contracargo; el riesgo se
  traslada a comprobantes falsos y a la aprobación manual.
- **Facturación**: el cobro no habilita factura fiscal. La venta web real sin
  SIN válido sigue siendo decisión de G16/T49.
- **Comentario obsoleto (resuelto en T02, 2026-12-01)**: `config/pagos.php` ya
  documenta PagosYa (sandbox/producción) y deja constancia de que Stripe y
  PayPal no habilitan cuentas de comercio en Bolivia.
- **Datos de la investigación**: comisiones y plazos son referenciales, tomados
  de fuentes públicas el 2026-11-26. Solo la cotización escrita obliga.

---

## 9. Fuentes

| Tema | Fuente |
|---|---|
| QR Simple: 0 %, Red Enlace/ASOBAN, validación manual | <https://bemorex.com/blog/pagos-digitales-qr-bolivia-integrar-negocio> · <https://www.redenlace.com.bo/productos-y-servicios/otros-servicios/simple-qr> |
| PagosYa: 0 %, Bs 249/mes, sin NIT, webhooks | <https://www.pagosya.com.bo/checkout-web-pagosya> · <https://www.pagosya.com.bo/guias/pasarelas-de-pago-bolivia> |
| Libélula: 2,5 %, 24 h, requisitos | <https://libelula.bo/soporte-libelula/> · <https://libelula.bo/registro-en-libelula> |
| PagosNet: 3–3,5 %, Bs 1.800, NIT | <https://bemorex.com/blog/ecommerce-en-bolivia-vender-online-pasarelas> |
| Stripe no opera en Bolivia | <https://stripe.com/es/global> |
| Paddle prohíbe bienes físicos y paga mensual | <https://www.paddle.com/help/start/intro-to-paddle/what-am-i-not-allowed-to-sell-on-paddle> · <https://www.paddle.com/help/manage/get-paid/when-and-how-do-i-get-paid> |
| Lemon Squeezy prohíbe físicos y está cerrado a nuevos vendedores | <https://docs.lemonsqueezy.com/help/getting-started/prohibited-products> · <https://founderpayouts.com/guides/lemon-squeezy-alternatives> |
| Gumroad: 10 % + USD 0,50, mínimo Bs 200 | <https://gumroad.com/pricing> · <https://gumroad.com/help/article/13-getting-paid.html> |
| QR interoperable y redes de adquirencia (BCB) | <https://www.bcb.gob.bo/webdocs/publicacionesbcb/2026/05/24/IVSP%202025vf.pdf> |

---

## 10. Fuera de alcance

- Integrar el proveedor, crear migraciones o tocar `config/pagos.php`.
- Contratar o pagar el plan mensual.
- Resolver facturación SIN, reembolsos o contracargos.
- Cambiar el alcance de HU-S3-01/HU-S3-02: si G9 cae en plan B, HU-S3-01 queda fuera.

**Trazabilidad**: `docs/18-plan-sprint-3.md` §3 (regla de G9) y §5 (decisiones
previas a D1); `Doc requerimientos/Cronograma Sprint 3.xlsx`, hoja 1.

---

## 11. Consecutivo de decisión

| Campo | Valor |
|---|---|
| Decisión G9 | PagosYa como proveedor de cobro |
| Cut-off D1 | Cumplido (13/12/2026 18:00) |
| `PAGOS_MODO` | `simulado` + `PAGOSYA_AMBIENTE=sandbox` |
| Pendientes T01/T40 | Dependencias externas (cotización contrato, compra E2E) |
