<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Contracts\PasarelaPago;
use App\Exceptions\DomainException;
use App\Models\Pago;
use App\Models\Venta;
use App\Services\PagosYaService;
use App\Services\StripeService;
use App\Services\VentaService;
use App\Support\Pagos\EntornoPagos;
use App\Support\Pagos\EstadoCheckout;
use App\Support\Pagos\VigenciaQr;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Pago en línea del pedido web (HU-3.4) y vuelta del checkout (T04).
 *
 * - `modo = simulado`  → aprueba el pedido y registra el pago sin cobrar de
 *   verdad. `EntornoPagos` impide que este modo arranque en producción.
 * - `modo = produccion` → crea el checkout de la pasarela configurada (PagosYa
 *   con QR o Stripe con tarjeta), guarda el `checkout_id` como pago `Pendiente`
 *   y muestra el QR o redirige. El pedido se acredita recién cuando llega el webhook firmado
 *   (`PagoWebhookController` o `StripeWebhookController`).
 * - `retorno` / `cancelado` son las URLs a las que el comprador vuelve: solo
 *   consultan el estado del checkout y lo muestran. Volver del checkout no
 *   acredita nada, ni siquiera cuando el proveedor dice `completed`.
 */
class PagoPedidoController extends Controller
{
    public function show(Venta $venta, string $token, PasarelaPago $pasarela): View
    {
        $this->validar($venta, $token);

        return view('catalogo.pago', [
            'venta' => $venta->load(['detalles.producto', 'cliente']),
            'token' => $token,
            'simulado' => $this->esSimulado(),
            // El nombre lo decide la pasarela: la vista no nombra proveedores.
            'pasarela' => $pasarela,
        ]);
    }

    public function store(
        Request $request,
        Venta $venta,
        string $token,
        VentaService $ventas,
        PasarelaPago $pasarela
    ): View|RedirectResponse {
        $this->validar($venta, $token);

        // Elección del comprador en la pantalla de pago. Sin elección manda la
        // pasarela, que es lo que hacía la tienda antes de ofrecer las dos vías.
        $metodo = $this->metodoElegido($request, $pasarela);

        if (! $this->esSimulado()) {
            return $this->iniciarCheckout($venta, $token, $pasarela, $metodo);
        }

        try {
            // T47: `pagarPedidoWeb` ya deja el `Pago`; no se crea a mano acá.
            $cobrado = $ventas->pagarPedidoWeb(
                $venta,
                $venta->user_id,
                $metodo === 'tarjeta' ? 'Tarjeta' : $pasarela->metodo(),
                'SIMULADO-'.$venta->id
            );
        } catch (DomainException $e) {
            return view('catalogo.pedido-estado', [
                'venta' => $venta->fresh(['detalles.producto', 'cliente']),
                'accion' => 'sin_cambios',
                'mensaje' => $e->getUserMessage(),
            ]);
        }

        return view('catalogo.pedido-estado', [
            'venta' => $cobrado->fresh(['detalles.producto', 'cliente']),
            'accion' => 'confirmado',
            'mensaje' => 'Pago aprobado en modo simulación. Gracias por tu compra: pasá por la tienda a recoger tu pedido.',
        ]);
    }

    /**
     * Vuelta satisfactoria del checkout (`success_url`).
     */
    public function retorno(Venta $venta, string $token, PasarelaPago $pasarela, VentaService $ventas): View
    {
        return $this->volverDelCheckout($venta, $token, $pasarela, $ventas, cancelado: false);
    }

    /**
     * Vuelta cancelada del checkout (`cancel_url`).
     *
     * También consulta el estado: el comprador puede haber pagado y después
     * tocar "volver", así que el mensaje no se decide por la URL de vuelta.
     */
    public function cancelado(Venta $venta, string $token, PasarelaPago $pasarela, VentaService $ventas): View
    {
        return $this->volverDelCheckout($venta, $token, $pasarela, $ventas, cancelado: true);
    }

    /**
     * Crea el checkout de la pasarela activa, guarda su identificador y manda al
     * comprador.
     *
     * El pago queda `Pendiente` con el `checkout_id` en `referencia`: es lo que
     * permite consultar el estado al volver y conciliar si el webhook no llega.
     * El pedido sigue `Pendiente` a propósito. El proveedor y el método los
     * informa la pasarela: QR para PagosYa, Tarjeta para Stripe.
     *
     * Si la pasarela devuelve QR se muestra en la propia tienda, aunque también
     * traiga `checkout_url`; el comprador vuelve a consultar el estado con la
     * ruta de retorno. Se redirige al proveedor cuando el comprador eligió
     * tarjeta o cuando la respuesta no trae QR.
     *
     * Antes de crear nada se concilia el intento anterior (ver
     * {@see reconciliarCheckoutPendiente()}): un pedido nunca queda con dos QR
     * pagables al mismo tiempo.
     */
    private function iniciarCheckout(
        Venta $venta,
        string $token,
        PasarelaPago $pasarela,
        string $metodo = 'qr'
    ): View|RedirectResponse {
        $previo = $this->checkoutPendiente($venta, $pasarela);

        if ($previo !== null) {
            $reanudado = $this->reconciliarCheckoutPendiente($venta, $token, $pasarela, $previo);

            if ($reanudado !== null) {
                return $reanudado;
            }
        }

        try {
            $checkout = $pasarela->crearCheckout($venta, $token);
        } catch (DomainException $e) {
            return view('catalogo.pedido-estado', [
                'venta' => $venta->fresh(['detalles.producto', 'cliente']),
                'accion' => 'sin_cambios',
                'mensaje' => $e->getUserMessage(),
            ]);
        }

        Pago::updateOrCreate(
            ['venta_id' => $venta->id],
            [
                'monto' => $venta->total,
                'metodo' => $metodo === 'tarjeta' ? 'Tarjeta' : $pasarela->metodo(),
                'estado' => 'Pendiente',
                'referencia' => $checkout['checkout_id'],
                'proveedor' => $pasarela->proveedor(),
                'estado_externo' => null,
                'expira_en' => $this->fechaDeVencimiento($checkout['expires_at'] ?? null),
            ]
        );

        // Con QR se paga dentro de la tienda: el comprador no sale del catálogo y
        // no depende de que el proveedor mantenga una página externa. Si pidió
        // tarjeta se manda a la página del proveedor aunque haya QR; sin URL ni
        // QR (Stripe, por ejemplo) también se va al proveedor.
        $muestraQr = $checkout['qr'] !== null && $metodo !== 'tarjeta';

        if ($muestraQr || $checkout['checkout_url'] === '') {
            return view('catalogo.pago-qr', [
                'venta' => $venta->fresh(['detalles.producto', 'cliente']),
                'token' => $token,
                'pasarela' => $pasarela,
                'qr' => $checkout['qr'],
                'vence_en' => $venta->pagos()->latest('id')->first()?->expira_en,
            ]);
        }

        return redirect()->away($checkout['checkout_url']);
    }

    /**
     * Pago `Pendiente` del pedido que ya apunta a un checkout de esta pasarela.
     *
     * Si existe, volver a "pagar" no puede crear otro checkout: el `order_id`
     * es fijo por pedido (`pixel-pedido-{id}`), así que un segundo checkout
     * sería otro QR pagable del mismo pedido. Un pago sin `referencia` (por
     * ejemplo una transferencia esperando aprobación) no cuenta.
     */
    private function checkoutPendiente(Venta $venta, PasarelaPago $pasarela): ?Pago
    {
        if ($pasarela->proveedor() !== PagosYaService::PROVEEDOR) {
            return null;
        }

        $pago = $venta->pagos()
            ->where('estado', 'Pendiente')
            ->where('proveedor', $pasarela->proveedor())
            ->whereNotNull('referencia')
            ->latest('id')
            ->first();

        if ($pago === null || trim((string) $pago->referencia) === '') {
            return null;
        }

        // El QR vale 5 minutos: un checkout vencido no se reutiliza, se emite
        // uno nuevo. El pedido sigue reservado hasta las 12 h.
        if ($pago->expira_en !== null && $pago->expira_en->isPast()) {
            return null;
        }

        return $pago;
    }

    /**
     * Reconcilia el checkout pendiente antes de cobrar de nuevo.
     *
     * - `completed` → no se crea nada: el banco ya cobró y falta el webhook.
     * - `pending` / `processing` → se reutiliza el mismo `checkout_id`: se repite
     *   el POST con el mismo `order_id`, que devuelve el QR de ese checkout y no
     *   uno nuevo. El comprador ve el mismo código.
     * - `expired` / `failed` / `cancelled` → el intento anterior ya no se puede
     *   pagar; se deja seguir para emitir uno nuevo.
     * - Estado desconocido o consulta caída → no se crea nada: emitir otro QR
     *   con un cobro sin confirmar es peor que pedirle al comprador que espere.
     *
     * Devuelve la vista a mostrar, o null cuando hay que crear el checkout.
     */
    private function reconciliarCheckoutPendiente(
        Venta $venta,
        string $token,
        PasarelaPago $pasarela,
        Pago $pago
    ): ?View {
        $referencia = trim((string) $pago->referencia);

        try {
            $estado = $pasarela->consultarEstado($referencia);
        } catch (DomainException $e) {
            Log::warning('No se pudo reconciliar el checkout pendiente antes de cobrar.', [
                'venta_id' => $venta->id,
                'checkout_id' => $referencia,
                'error' => $e->getMessage(),
            ]);

            // En sandbox la consulta siempre falla con 401: avisar de un cobro
            // abierto sin confirmar confundiría, porque no hay cobro real.
            return $this->vistaEstado(
                $venta,
                'sin_cambios',
                $this->esSandboxDePrueba($pasarela)
                    ? $this->avisoSandbox()
                    : 'Ya hay un cobro abierto para este pedido y no pudimos confirmar su estado. '
                        .'No pagues de nuevo: volvé a entrar en unos minutos o escribinos con el número de pedido.'
            );
        }

        $pago->update([
            'proveedor' => $pasarela->proveedor(),
            'estado_externo' => $estado->estado === '' ? null : substr($estado->estado, 0, 40),
        ]);

        if ($estado->acredita()) {
            Log::warning('Se pidió pagar un pedido cuyo checkout ya está completed.', [
                'venta_id' => $venta->id,
                'checkout_id' => $referencia,
            ]);

            return $this->vistaEstado(
                $venta,
                'sin_cambios',
                'El banco ya confirmó el pago de este pedido: no hace falta pagar de nuevo. '
                .'Estamos registrando la acreditación.'
            );
        }

        if (in_array($estado->estado, [EstadoCheckout::PENDIENTE, EstadoCheckout::PROCESANDO], true)) {
            Log::info('Se reutiliza el checkout pendiente del pedido.', [
                'venta_id' => $venta->id,
                'checkout_id' => $referencia,
                'estado' => $estado->estado,
            ]);

            return null;
        }

        if (! $estado->esConocido()) {
            return $this->vistaEstado(
                $venta,
                'sin_cambios',
                'No pudimos confirmar el estado del cobro anterior. '
                .'No pagues de nuevo: volvé a entrar en unos minutos.',
                $this->urlReintento($venta, $token)
            );
        }

        // Vencido, fallido o cancelado: ese checkout ya no se puede pagar.
        return null;
    }

    /**
     * Vencimiento del QR: hora local y con tope de 5 minutos, aunque el
     * proveedor informe uno más largo. {@see VigenciaQr}
     */
    private function fechaDeVencimiento(mixed $valor): ?Carbon
    {
        return VigenciaQr::desde($valor);
    }

    /**
     * Resuelve qué mostrar al comprador según el pedido y el estado real del
     * checkout. No cambia el estado del pedido: eso lo hace el webhook firmado.
     */
    private function volverDelCheckout(
        Venta $venta,
        string $token,
        PasarelaPago $pasarela,
        VentaService $ventas,
        bool $cancelado
    ): View {
        $this->validar($venta, $token);

        $venta->refresh();
        $pago = $venta->pagos()->latest('id')->first();
        $referenciaDelPago = $pago?->referencia;
        $referencia = trim((string) ($referenciaDelPago ?? ''));

        if ($referencia === '') {
            return $this->vistaEstado(
                $venta,
                'sin_cambios',
                'No encontramos un checkout de pago para este pedido. Si ya pagaste, escribinos con el número de pedido.'
            );
        }

        if ($this->esSimulado()) {
            return $this->vistaEstado(
                $venta,
                'sin_cambios',
                'Este pedido está en modo simulación: no hay un cobro externo que consultar.'
            );
        }

        // Demostración: el sandbox no cobra ni manda callbacks, así que el botón
        // «Ya pagué» es lo que acredita el pedido.
        if ($this->confirmaPagoDePrueba($pasarela)) {
            return $this->confirmarPagoDePrueba($venta, $pasarela, $referencia, $ventas);
        }

        try {
            $estado = $pasarela->consultarEstado($referencia);
        } catch (DomainException $e) {
            Log::warning('No se pudo consultar el checkout al volver del pago.', [
                'venta_id' => $venta->id,
                'checkout_id' => $referencia,
                'error' => $e->getMessage(),
            ]);

            return $this->vistaEstado($venta, 'sin_cambios', $this->mensajeDeConsultaFallida($e, $pasarela));
        }

        // T02: quién cobró y qué dijo el proveedor, sin tocar `estado`. El pago
        // sigue `Pendiente` hasta el webhook firmado, pero el caso «el banco
        // confirmó y el webhook no llegó» queda consultable en la tabla.
        $pago?->update([
            'proveedor' => $pasarela->proveedor(),
            'estado_externo' => $estado->estado === '' ? null : substr($estado->estado, 0, 40),
        ]);

        return $this->mensajeSegunEstado($venta, $estado, $token, $cancelado);
    }

    /**
     * ¿El botón «Ya pagué» debe acreditar el pedido sin banco?
     *
     * Solo con el sandbox de PagosYa, que no cobra ni envía callbacks, y solo
     * fuera de producción: ahí el pago acredita únicamente con el webhook
     * firmado, porque un botón que da por cobrado el pedido cobraría de mentira.
     */
    private function confirmaPagoDePrueba(PasarelaPago $pasarela): bool
    {
        return $this->esSandboxDePrueba($pasarela) && ! app()->environment('production');
    }

    /**
     * Acredita el pedido de prueba con el mismo cobro que usa el mostrador y el
     * webhook: deja el `Pago` completado, el ingreso y manda el correo de
     * agradecimiento. El método sale del pago abierto (QR), no del proveedor.
     */
    private function confirmarPagoDePrueba(
        Venta $venta,
        PasarelaPago $pasarela,
        string $referencia,
        VentaService $ventas
    ): View {
        if ($venta->estado !== 'Pendiente') {
            $pagado = $venta->estado === 'Pagado';

            return $this->vistaEstado(
                $venta,
                $pagado ? 'confirmado' : 'cancelado',
                $pagado
                    ? 'Pago confirmado. Gracias por tu compra: pasá por la tienda a recoger tu pedido.'
                    : "Tu pedido figura como {$venta->estado}. Si tenés dudas, escribinos con el número de pedido."
            );
        }

        try {
            $cobrado = $ventas->pagarPedidoWeb($venta, $venta->user_id, $pasarela->metodo(), $referencia);
        } catch (DomainException $e) {
            return $this->vistaEstado($venta, 'sin_cambios', $e->getUserMessage());
        }

        return $this->vistaEstado(
            $cobrado,
            'confirmado',
            'Pago de prueba confirmado. Gracias por tu compra: pasá por la tienda a recoger tu pedido.'
        );
    }

    private function mensajeSegunEstado(Venta $venta, EstadoCheckout $estado, string $token, bool $cancelado): View
    {
        if ($venta->estado === 'Pagado') {
            return $this->vistaEstado($venta, 'confirmado', 'Pago confirmado. Gracias por tu compra: pasá por la tienda a recoger tu pedido.');
        }

        if ($venta->estado !== 'Pendiente') {
            return $this->vistaEstado(
                $venta,
                'cancelado',
                "Tu pedido figura como {$venta->estado}. Si tenés dudas, escribinos con el número de pedido."
            );
        }

        if ($estado->acredita()) {
            // El banco cobró pero el webhook todavía no llegó. El retorno NO
            // acredita: solo el webhook firmado cambia el estado. Se avisa para
            // que el comprador no pague dos veces y queda el rastro para conciliar.
            Log::warning('La pasarela informa el checkout como completed sin webhook registrado.', [
                'venta_id' => $venta->id,
                'checkout_id' => $estado->checkoutId,
                'monto' => $estado->monto,
                'moneda' => $estado->moneda,
            ]);

            return $this->vistaEstado(
                $venta,
                'sin_cambios',
                'El banco confirmó tu pago y estamos registrando la acreditación. '
                .'El pedido se actualiza en los próximos segundos: no hace falta pagar de nuevo.'
            );
        }

        if (in_array($estado->estado, [EstadoCheckout::PENDIENTE, EstadoCheckout::PROCESANDO], true)) {
            return $this->vistaEstado(
                $venta,
                'sin_cambios',
                'Tu pago está en proceso: el banco todavía no confirma la operación. '
                .'Volvé a entrar en unos segundos.'
            );
        }

        if (! $estado->esConocido()) {
            return $this->vistaEstado(
                $venta,
                'sin_cambios',
                'No pudimos confirmar el estado del pago con la pasarela. '
                .'Si ya pagaste, volvé a entrar en unos minutos.',
                $this->urlReintento($venta, $token)
            );
        }

        return $this->vistaEstado(
            $venta,
            'cancelado',
            $cancelado
                ? 'Volviste sin completar el pago. Tu pedido sigue reservado por unos minutos.'
                : 'El checkout de pago venció o no se completó. Tu pedido sigue reservado por unos minutos.',
            $this->urlReintento($venta, $token)
        );
    }

    private function vistaEstado(Venta $venta, string $accion, string $mensaje, ?string $reintentar = null): View
    {
        return view('catalogo.pedido-estado', [
            'venta' => $venta->fresh(['detalles.producto', 'cliente']),
            'accion' => $accion,
            'mensaje' => $mensaje,
            'reintentar' => $reintentar,
        ]);
    }

    private function urlReintento(Venta $venta, string $token): string
    {
        return route('pedido.pagar.form', ['venta' => $venta->id, 'token' => $token]);
    }

    /**
     * Vía de pago elegida en la pantalla: `tarjeta` o `qr`. Cualquier otro
     * valor, o ninguno, deja el comportamiento normal de la pasarela.
     *
     * PagosYa no acepta la vía en el cuerpo del checkout: la página del
     * proveedor muestra las dos. Acá solo decide si el QR se pinta en la
     * tienda o si el comprador sale al proveedor. La tarjeta se acepta solo
     * cuando está disponible, porque el botón muestra «No disponible».
     */
    private function metodoElegido(Request $request, PasarelaPago $pasarela): string
    {
        $metodo = strtolower(trim((string) $request->input('metodo', '')));

        return $metodo === 'tarjeta' && $this->tarjetaCobrable($pasarela) ? 'tarjeta' : 'qr';
    }

    /**
     * La pasarela de QR también cobra tarjeta, pero esa integración sigue en
     * pausa. Se cobra tarjeta cuando es la única vía (Stripe) o cuando
     * `PAGOS_TARJETA` indica que el cobro funciona.
     */
    private function tarjetaCobrable(PasarelaPago $pasarela): bool
    {
        return $pasarela->metodo() !== 'QR' || (bool) config('pagos.tarjeta_habilitada');
    }

    /**
     * Mensaje del retorno cuando no se pudo consultar el estado del checkout.
     *
     * El sandbox de PagosYa rechaza `get-checkout-status` con `401` (docs/19
     * §7.3), así que decirle al comprador que «la pasarela rechazó nuestras
     * credenciales» es engañoso: no hay credenciales malas, el ambiente de
     * prueba simplemente no informa estados. En producción se conserva el
     * mensaje del proveedor, que ahí sí describe un problema real.
     */
    private function mensajeDeConsultaFallida(DomainException $e, PasarelaPago $pasarela): string
    {
        if ($this->esSandboxDePrueba($pasarela)) {
            return $this->avisoSandbox();
        }

        return $e->getUserMessage();
    }

    /**
     * Texto único del aviso de sandbox, para que el retorno y el reintento
     * digan lo mismo.
     */
    private function avisoSandbox(): string
    {
        return 'Este es un pago de prueba: el sandbox de la pasarela no confirma cobros. '
            .'En producción vas a ver acá el estado real del pago.';
    }

    /**
     * ¿La consulta corre contra el sandbox de PagosYa? Solo ese proveedor tiene
     * un ambiente de prueba separado de producción.
     */
    private function esSandboxDePrueba(PasarelaPago $pasarela): bool
    {
        return $pasarela->proveedor() === PagosYaService::PROVEEDOR
            && config('pagos.pagosya.ambiente') === 'sandbox';
    }

    private function esSimulado(): bool
    {
        return config('pagos.modo') === 'simulado';
    }

    private function validar(Venta $venta, string $token): void
    {
        $modo = (string) config('pagos.modo');

        abort_unless(in_array($modo, EntornoPagos::MODOS, true), 404);

        // Solo las pasarelas implementadas pueden cobrar en producción: otra
        // clave en `PAGOS_PROVEEDOR` es un error de configuración, no un cobro.
        $proveedor = (string) config('pagos.proveedor');

        abort_if(
            $modo !== 'simulado'
                && $proveedor !== ''
                && ! in_array($proveedor, [PagosYaService::PROVEEDOR, StripeService::PROVEEDOR], true),
            404
        );

        abort_unless($venta->origen === 'web', 404);
        abort_unless(
            is_string($venta->token_confirmacion)
                && $venta->token_confirmacion !== ''
                && hash_equals($venta->token_confirmacion, $token),
            404
        );
    }
}
