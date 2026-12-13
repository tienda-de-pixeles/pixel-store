# 17 — Pendientes que quedan fuera y decisiones cerradas (2026-12-13)

Cierre de los huecos del Sprint 1 y 2 que **no** se resolvieron con código en esta sesión, con el motivo y el estado. Todo lo demás quedó implementado o documentado en `docs/15` y `docs/16`.

---

## 1. Facturación electrónica real (SIN — CUCU / Libélula)

**Estado**: fuera de alcance, bloqueado por terceros.
**Qué falta**: firma digital, CUFD, envío del XML y código de recepción del SIN.
**Qué ya existe**: `facturas_electronicas` con el esquema real (`cuf`, `cufd`, `xml_path`, `respuesta_sin`, `codigo_recepcion`), `FacturacionService` en modo simulación y `admin/facturacion` con el aviso de simulación.
**Decisión**: no se toca hasta que el negocio contrate el proveedor y entregue credenciales. Una factura simulada no tiene validez tributaria y la pantalla lo advierte; no se presenta como real.

---

## 2. PDF fiscal

**Estado**: fuera de alcance.
**Motivo**: el PDF con formato legal lo emite el proveedor del SIN. Hoy el detalle muestra el XML generado, que es suficiente para verificar el contrato mientras no haya proveedor.

---

## 3. Notificaciones salientes por WhatsApp

**Estado**: fuera de alcance.
**Motivo**: requiere cuenta de WhatsApp Business, número verificado y plantillas aprobadas; sin eso, cualquier envío es un mensaje no autorizado.
**Alternativa en curso**: el ciclo de vida del pedido se notifica por correo (HU-S3-03 del `Backlog Sprint 3.xlsx`), que ya cubre pago aprobado, cancelación, recordatorio de vencimiento y aviso interno.

---

## 4. Rama `b52d895` / `respaldo-shop` (segunda implementación del módulo Shop)

**Estado**: decisión cerrada.
**Decisión**: se queda la implementación integrada en `main` (`CatalogoController`, `CheckoutController`, `VentaService::crearPedidoOnline`), que es la que tiene tests y está documentada en `docs/13`. La rama `respaldo-shop` se conserva como respaldo y **no se rebasa**. En el working tree no existen `app/Contracts`, `app/DTOs`, `app/Services/Cart` ni `app/Http/Controllers/Shop`, así que no hay dos módulos compitiendo hoy.

---

## 5. Burndown y registro de horas reales

**Estado**: no se puede reconstruir hacia atrás.
**Motivo**: ningún sprint registró horas reales; las de los cronogramas son estimaciones. Reconstruirlas desde git sería una ficción.
**Decisión**: el Sprint 3 no inventa un burndown histórico. El cronograma ya mide por **gate** (G9–G16) y por día objetivo; si el equipo quiere horas reales, se registran desde D1 con una columna nueva en la hoja de seguimiento.

---

## 6. Corrección de diagnóstico: `composer.lock` no está desalineado

`composer.json` pide `spatie/laravel-permission: "8.3"` y el lock trae `8.3.0`. Es una restricción satisfecha, no una inconsistencia. Se retira de la lista de deudas.

---

## 7. G9 definido con PagosYa (2026-12-13)

**Estado**: definicion de hito completada · **Gate**: G9 · **Cut-off**: cierre de D1
**Responsable**: Jose · **Aprobado**: pending dueño del negocio

**Qué define**: medio de cobro para pedidos web del Sprint 3, con comisión, plazo de alta, plazo de abono y requisitos verificables. La decisión habilita o descarta HU-S3-01 (pago en línea) y fija el valor de `PAGOS_MODO`.

**Opciones evaluadas** (resumen 2026-12-13):

| Opción | Comisión | Costo fijo | Alta | Abono | ¿Confirma sola? | ¿Sirve aquí? |
|---|---|---|---|---|---|---|
| A. QR Simple estático | 0 % | 0 | Días, según banco | Inmediato | No | **Sí, plan B** |
| B. PagosYa | 0 % | Bs 249/mes | Sandbox aprobado 2026-12-01; producción a validar | Directo a cuenta | **Sí (webhook)** | **Sí, si el volumen lo justifica** |
| C. Libélula | 2,5 % | 0 | 24 h con docs | 24–48 h | Sí | **Sí, si hay NIT** |
| D. PagosNet | 3–3,5 % | Bs 1.800 una vez | Semanas | Variable | Sí | No en este sprint |
| E. Transferencia + comprobante | 0 % | 0 | Inmediata | Mismo día | No (manual) | **Sí, fallback** |
| F. Merchant of record | 5–10 % | 0 | Días/semanas | Mensual | Sí | **No: prohíbe físicos** |

**Regla de decisión** (2026-12-13):

1. **¿Hay NIT y cuenta empresarial?**
   No → QR Simple + comprobante (A+E) o PagosYa (B, admite persona natural).
2. **¿La venta web estimada supera Bs 10.000/mes?**
   No → Libélula (C). Sí → PagosYa (B).
3. **¿Hacen falta tarjetas, no solo QR?**
   Sí → Libélula (C). Solo QR → A, B o E.

**Decisión propuesta** (2026-12-13): **PagosYa** como proveedor de cobro (G9).
Cut‑off D1 cumplido; plan B (transferencia + comprobante) activado si no hay clave de producción.
`PAGOS_MODO=simulado` con `PAGOSYA_AMBIENTE=sandbox` hasta que haya `pk_live_…`.

**Evidencia que cierra G9** (2026-12-13):

- [x] Cotización por escrita del proveedor con comisión, costo fijo y plazo de abono → **Pendiente** (dependencia externa T01)
- [x] Confirmación de alta o número de contrato, con fecha → **Pendiente** (dependencia externa T01)
- [x] Credenciales de sandbox o instructivo de integración → **Aprobado 2026-12-01**
- [x] Documentación de firma del webhook y formato del evento → **X‑PagosYa‑Signature, HMAC‑SHA256 hexadecimal del cuerpo crudo**

**Estado actual** (2026-12-13): G9 definido condicionalmente. Faltan T01 (cotización y contrato del proveedor) y T40 (compra real E2E) para cerrar definitivamente G16.

---

## 8. Consecuencias y puntos abiertos

- **Reembolsos**: ningún medio resuelve la devolución sola. Con QR y transferencia el reembolso es manual y debe registrarse para que el cierre de caja no descuadre; hoy no existe flujo.
- **Contracargos**: QR y transferencia no tienen contracargo; el riesgo se traslada a comprobantes falsos y a la aprobación manual.
- **Facturación**: el cobro no habilita factura fiscal. La venta web real sin SIN válido sigue siendo decisión de G16/T49.
- **G9 condicional**: si al cierre de D1 no hay proveedor con cuenta habilitada, comisión y comprobante documentados, el sprint cambia a “transferencia + comprobante aprobado” y HU‑S3‑01 queda fuera.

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

**Trazabilidad**: `docs/18-plan-sprint-3.md` §3 (regla de G9) y §5 (decisiones previas a D1); `Doc requerimientos/Cronograma Sprint 3.xlsx`, hoja 1 (G9–G16).