<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\PasarelaPago;
use App\Exceptions\DomainException;
use App\Models\Venta;
use App\Support\Pagos\EstadoCheckout;
use App\Support\Pagos\ReferenciaPedido;
use App\Support\Pagos\VigenciaQr;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Checkout hospedado de PagosYa.
 *
 * El navegador nunca ve la API key: el checkout se crea desde el servidor y al
 * comprador solo se le entrega la `checkout_url` que devuelve el proveedor.
 *
 * El `order_id` sale de {@see ReferenciaPedido}, que es el mismo formato que el
 * webhook usa para encontrar el pedido. `success_url` y `cancel_url` vuelven a
 * las rutas de retorno propias, que solo **informan**: el pago real se confirma
 * por webhook, no por el retorno del navegador.
 *
 * {@see consultarEstado()} cubre el otro extremo: saber qué pasó con un
 * checkout cuando el webhook no llegó (el sandbox no envía webhooks) o cuando
 * hay que revisar un cobro dudoso antes de conciliarlo.
 */
class PagosYaService implements PasarelaPago
{
    /** Identificador del proveedor tal como se guarda en `pagos` y `pago_eventos`. */
    public const PROVEEDOR = 'pagosya';

    public function proveedor(): string
    {
        return self::PROVEEDOR;
    }

    public function metodo(): string
    {
        return 'QR';
    }

    public function nombre(): string
    {
        return 'PagosYa';
    }

    /**
     * Crea el checkout y devuelve lo que necesita el comprador para pagar.
     *
     * El `checkout_id` es lo único que permite consultar el estado después, así
     * que quien llama tiene que guardarlo: es la `referencia` del pago.
     *
     * En producción PagosYa devuelve `checkout_url` y se redirige. El sandbox no
     * la devuelve: entrega `qr_code` (un QR no pagable) y `warning`, así que la
     * tienda muestra el QR en lugar de fallar. Las dos respuestas son válidas.
     *
     * @return array{
     *     checkout_url: string,
     *     checkout_id: string,
     *     expires_at: ?string,
     *     qr: array{imagen: ?string, codigo: ?string, aviso: ?string}|null
     * }
     *
     * @throws DomainException si falta la API key o el proveedor no responde con
     *                         un checkout utilizable (el comprador ve el mensaje)
     */
    public function crearCheckout(Venta $venta, string $token): array
    {
        return $this->enviarCheckout($this->cuerpo($venta, $token), $venta->id);
    }

    /**
     * Cobro QR del mostrador (POS).
     *
     * Todavía no existe la venta, así que no hay pedido web: el `order_id` va
     * con prefijo propio (`pixel-pos-…`) y el webhook no lo acredita. El cajero
     * confirma la venta cuando el cliente muestra el pago.
     *
     * @return array{
     *     checkout_url: string,
     *     checkout_id: string,
     *     expires_at: ?string,
     *     qr: array{imagen: ?string, codigo: ?string, aviso: ?string}|null
     * }
     *
     * @throws DomainException si falta la API key o el proveedor no responde
     */
    public function crearCheckoutMostrador(float $monto, string $operacion): array
    {
        // `order_id` solo admite [A-Za-z0-9._-]: el UUID del POS se limpia.
        $limpio = substr((string) preg_replace('/[^A-Za-z0-9]/', '', $operacion), 0, 40);
        $destino = route('admin.ventas.create');

        return $this->enviarCheckout([
            'amount' => round($monto, 2),
            'currency' => (string) config('pagos.pagosya.moneda', 'BOB'),
            'order_id' => 'pixel-pos-'.($limpio !== '' ? $limpio : now()->format('YmdHis')),
            'success_url' => $destino,
            'cancel_url' => $destino,
            'expiration_minutes' => VigenciaQr::minutos(),
        ], null);
    }

    /**
     * POST del checkout a PagosYa y lectura de la respuesta.
     *
     * @param  array<string, mixed>  $cuerpo
     * @return array{
     *     checkout_url: string,
     *     checkout_id: string,
     *     expires_at: ?string,
     *     qr: array{imagen: ?string, codigo: ?string, aviso: ?string}|null
     * }
     *
     * @throws DomainException
     */
    private function enviarCheckout(array $cuerpo, ?int $ventaId): array
    {
        $apiKey = trim((string) config('pagos.pagosya.api_key'));

        if ($apiKey === '') {
            Log::error('PagosYa sin PAGOSYA_API_KEY: no se puede crear el checkout.', [
                'venta_id' => $ventaId,
            ]);

            throw new DomainException(
                'El pago en línea no está disponible en este momento. '
                .'Escribinos para coordinar el retiro en tienda de tu pedido.'
            );
        }

        $url = $this->urlCheckout();

        try {
            $respuesta = Http::withToken($apiKey)
                ->acceptJson()
                ->asJson()
                ->timeout(15)
                ->post($url, $cuerpo);
        } catch (ConnectionException $e) {
            Log::error('PagosYa inaccesible al crear el checkout.', [
                'venta_id' => $ventaId,
                'error' => $e->getMessage(),
            ]);

            throw new DomainException(
                'No pudimos conectar con la pasarela de pago. Probá de nuevo en unos minutos.'
            );
        }

        // Un `order_id` repetido con un checkout todavía abierto: el proveedor
        // no crea otro, lo rechaza. Se avisa con el mensaje del comprador para
        // que consulte el intento anterior en vez de "fallar" sin explicación.
        if ($respuesta->status() === 409) {
            Log::warning('PagosYa rechazó el checkout por order_id duplicado.', [
                'venta_id' => $ventaId,
                'cuerpo' => $respuesta->json(),
            ]);

            throw new DomainException(
                'Ya hay un cobro abierto para este pedido. Esperá un minuto y volvé a consultar el estado.'
            );
        }

        $checkoutUrl = trim((string) ($respuesta->json('checkout_url') ?? ''));
        $checkoutId = trim((string) ($respuesta->json('checkout_id') ?? $respuesta->json('id') ?? ''));
        $expira = $this->vencimientoDeLaRespuesta($respuesta->json());
        $qr = $this->qrDeLaRespuesta($respuesta->json());

        // Sin URL ni QR no hay forma de que el comprador pague: es un error del
        // proveedor, no un checkout válido.
        if (! $respuesta->successful() || $checkoutId === '' || ($checkoutUrl === '' && $qr === null)) {
            Log::error('PagosYa no devolvió un checkout utilizable.', [
                'venta_id' => $ventaId,
                'status' => $respuesta->status(),
                'cuerpo' => $respuesta->json(),
            ]);

            throw new DomainException(
                'No pudimos iniciar el pago en línea. '
                .'Probá de nuevo o escribinos para coordinar el retiro en tienda.'
            );
        }

        return [
            'checkout_url' => $checkoutUrl,
            'checkout_id' => $checkoutId,
            'expires_at' => $expira,
            'qr' => $qr,
        ];
    }

    /**
     * `expires_at` del checkout: es el vencimiento real del QR (5 minutos en
     * producción). Se devuelve como texto tal como llega; quien llama lo
     * convierte a fecha. Si el proveedor no lo manda, queda null.
     */
    private function vencimientoDeLaRespuesta(mixed $datos): ?string
    {
        if (! is_array($datos)) {
            return null;
        }

        $anidado = is_array($datos['data'] ?? null) ? $datos['data'] : [];
        $valor = trim((string) ($datos['expires_at'] ?? $anidado['expires_at'] ?? ''));

        return $valor !== '' ? $valor : null;
    }

    /**
     * Extrae el QR de la respuesta del checkout.
     *
     * Producción devuelve `qr.data_url` (imagen PNG en base64); el sandbox
     * devuelve `qr_code` (texto ficticio) y un `warning` que explica que no es
     * pagable. Solo se acepta una imagen `data:image/…`: cualquier otro esquema
     * no se pinta en el `<img>`.
     *
     * @return array{imagen: ?string, codigo: ?string, aviso: ?string}|null
     */
    private function qrDeLaRespuesta(mixed $datos): ?array
    {
        if (! is_array($datos)) {
            return null;
        }

        $qr = is_array($datos['qr'] ?? null) ? $datos['qr'] : [];

        $imagen = trim((string) ($qr['data_url'] ?? ''));
        $codigo = trim((string) ($datos['qr_code'] ?? $qr['code'] ?? ''));
        $aviso = trim((string) ($datos['warning'] ?? ''));

        if (! str_starts_with($imagen, 'data:image/')) {
            $imagen = '';
        }

        if ($imagen === '' && $codigo === '') {
            return null;
        }

        return [
            'imagen' => $imagen !== '' ? $imagen : null,
            'codigo' => $codigo !== '' ? $codigo : null,
            'aviso' => $aviso !== '' ? $aviso : null,
        ];
    }

    /**
     * Consulta el estado de un checkout (`get-checkout-status`).
     *
     * Contrato de PagosYa: `GET …/get-checkout-status?checkout_id=<uuid>` con
     * `Authorization: Bearer <API key>`. El `checkout_id` viaja como query
     * param, no en el cuerpo (la doc del proveedor muestra ese `status_url`
     * listo para llamar). La consulta no acredita nada; devuelve el estado con
     * su monto y moneda para que quien llama decida.
     *
     * Solo sirve para checkouts de **producción**: el proveedor confirmó el
     * 2026-12-09 que el endpoint consulta operaciones reales y rechaza los
     * checkouts del sandbox con `401`, aunque la API key sea válida
     * (`docs/19` §7.3).
     *
     * @throws DomainException si falta la API key, el proveedor no responde o
     *                         responde con un error (el mensaje es apto para el usuario)
     */
    public function consultarEstado(string $checkoutId): EstadoCheckout
    {
        $checkoutId = trim($checkoutId);

        if ($checkoutId === '') {
            throw new DomainException(
                'No podemos consultar el pago: falta el identificador del checkout.'
            );
        }

        $apiKey = trim((string) config('pagos.pagosya.api_key'));

        if ($apiKey === '') {
            Log::error('PagosYa sin PAGOSYA_API_KEY: no se puede consultar el estado del checkout.', [
                'checkout_id' => $checkoutId,
            ]);

            throw new DomainException(
                'El pago en línea no está disponible en este momento. '
                .'Escribinos para coordinar el retiro en tienda de tu pedido.'
            );
        }

        try {
            $respuesta = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout(15)
                ->get($this->urlEstado(), ['checkout_id' => $checkoutId]);
        } catch (ConnectionException $e) {
            Log::error('PagosYa inaccesible al consultar el estado del checkout.', [
                'checkout_id' => $checkoutId,
                'error' => $e->getMessage(),
            ]);

            throw new DomainException(
                'No pudimos conectar con la pasarela de pago. Probá de nuevo en unos minutos.'
            );
        }

        if ($respuesta->failed()) {
            Log::error('PagosYa no devolvió el estado del checkout.', [
                'checkout_id' => $checkoutId,
                'status' => $respuesta->status(),
                'cuerpo' => $respuesta->json(),
            ]);

            throw new DomainException($this->mensajeEstadoFallido($respuesta->status()));
        }

        $datos = $respuesta->json();

        if (! is_array($datos)) {
            Log::error('PagosYa devolvió un estado ilegible.', [
                'checkout_id' => $checkoutId,
                'cuerpo' => $respuesta->body(),
            ]);

            throw new DomainException(
                'No pudimos interpretar la respuesta de la pasarela de pago. Probá de nuevo en unos minutos.'
            );
        }

        return EstadoCheckout::desdeRespuesta($datos, $checkoutId);
    }

    /**
     * @return array<string, mixed>
     */
    private function cuerpo(Venta $venta, string $token): array
    {
        $retorno = route('pedido.pago.retorno', [
            'venta' => $venta->id,
            'token' => $token,
        ]);

        $retornoCancelado = route('pedido.pago.cancelado', [
            'venta' => $venta->id,
            'token' => $token,
        ]);

        return [
            'amount' => round((float) $venta->total, 2),
            'currency' => (string) config('pagos.pagosya.moneda', 'BOB'),
            'order_id' => ReferenciaPedido::para($venta->id),
            'success_url' => $retorno,
            'cancel_url' => $retornoCancelado,
            // Solo lo documentado por PagosYa: `metadata` no está en el contrato
            // y el endpoint puede rechazar la solicitud por un campo de más.
            'expiration_minutes' => VigenciaQr::minutos(),
        ];
    }

    /**
     * Mensaje para el usuario según el error del proveedor: distinguir un
     * checkout inexistente de un límite de consultas evita reintentos inútiles.
     */
    private function mensajeEstadoFallido(int $status): string
    {
        return match (true) {
            $status === 404 => 'La pasarela no reconoce ese checkout: el pago no se inició o ya venció.',
            $status === 429 => 'La pasarela nos pidió esperar unos segundos antes de volver a consultar.',
            $status === 401 => 'La pasarela rechazó nuestras credenciales. Escribinos para coordinar el retiro en tienda.',
            default => 'No pudimos consultar el estado del pago. Probá de nuevo en unos minutos.',
        };
    }

    /**
     * Endpoint de consulta de estado: es el mismo para sandbox y producción.
     */
    private function urlEstado(): string
    {
        return (string) config('pagos.pagosya.urls.estado');
    }

    /**
     * Endpoint según `PAGOSYA_AMBIENTE`: sandbox y producción son URLs distintas.
     */
    private function urlCheckout(): string
    {
        $ambiente = (string) config('pagos.pagosya.ambiente', 'sandbox');

        return (string) config(
            "pagos.pagosya.urls.{$ambiente}",
            config('pagos.pagosya.urls.sandbox')
        );
    }
}
