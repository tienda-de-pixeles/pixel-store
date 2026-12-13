<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Pago;
use App\Models\Venta;
use App\Support\Pagos\ReferenciaPedido;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PagoCheckoutTest extends TestCase
{
    use DatabaseTransactions;

    private const URL_SANDBOX = 'https://sandbox.pagosya.test/functions/v1/sandbox-create-checkout';

    private const URL_PROD = 'https://api.pagosya.test/functions/v1/create-external-checkout';

    private const URL_ESTADO = 'https://sandbox.pagosya.test/functions/v1/get-checkout-status';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pagos.modo' => 'produccion',
            'pagos.proveedor' => 'pagosya',
            'pagos.pagosya.ambiente' => 'sandbox',
            'pagos.pagosya.api_key' => 'sk_test_prueba',
            'pagos.pagosya.moneda' => 'BOB',
            'pagos.pagosya.urls.sandbox' => self::URL_SANDBOX,
            'pagos.pagosya.urls.produccion' => self::URL_PROD,
            'pagos.pagosya.urls.estado' => self::URL_ESTADO,
        ]);
    }

    public function test_en_produccion_crea_el_checkout_y_redirige_al_proveedor(): void
    {
        Http::fake([
            self::URL_SANDBOX => Http::response([
                'checkout_id' => 'chk_1',
                'checkout_url' => 'https://checkout.pagosya.test/chk_1',
                'status' => 'pending',
            ]),
        ]);

        $venta = $this->crearPedido();

        $this->post($this->urlPagar($venta))
            ->assertRedirect('https://checkout.pagosya.test/chk_1');

        Http::assertSent(function (Request $request) use ($venta): bool {
            return $request->url() === self::URL_SANDBOX
                && $request->hasHeader('Authorization', 'Bearer sk_test_prueba')
                && (float) $request['amount'] === 100.0
                && $request['currency'] === 'BOB'
                && $request['order_id'] === ReferenciaPedido::para($venta->id)
                // `metadata` no está en el contrato de PagosYa: no se envía.
                && ! isset($request['metadata'])
                && $request['expiration_minutes'] === 5
                && $request['success_url'] === route('pedido.pago.retorno', [
                    'venta' => $venta->id,
                    'token' => $venta->token_confirmacion,
                ])
                && $request['cancel_url'] === route('pedido.pago.cancelado', [
                    'venta' => $venta->id,
                    'token' => $venta->token_confirmacion,
                ]);
        });

        // El retorno del navegador no acredita: eso lo hace el webhook firmado.
        // El pago queda Pendiente con el checkout_id, que es lo que permite
        // consultar el estado cuando se vuelve del checkout.
        $this->assertSame('Pendiente', $venta->fresh()->estado);
        $this->assertDatabaseHas('pagos', [
            'venta_id' => $venta->id,
            'estado' => 'Pendiente',
            'referencia' => 'chk_1',
        ]);
    }

    public function test_la_url_del_checkout_cambia_con_el_ambiente(): void
    {
        config(['pagos.pagosya.ambiente' => 'produccion']);

        Http::fake([
            self::URL_PROD => Http::response([
                'checkout_id' => 'chk_prod',
                'checkout_url' => 'https://checkout.pagosya.test/chk_prod',
                'status' => 'pending',
            ]),
        ]);

        $this->post($this->urlPagar($this->crearPedido()))
            ->assertRedirect('https://checkout.pagosya.test/chk_prod');

        Http::assertSent(fn (Request $request): bool => $request->url() === self::URL_PROD);
    }

    public function test_el_sandbox_sin_checkout_url_muestra_el_qr_en_vez_de_fallar(): void
    {
        Http::fake([
            self::URL_SANDBOX => Http::response([
                'checkout_id' => '234a0fa5-c114-4c80-83f6-6dbe1d3375a1',
                'status' => 'pending',
                'qr_code' => 'PAGOSYA-SANDBOX:abc:NON_PAYABLE',
                'warning' => 'El QR del sandbox no es pagable.',
            ], 201),
        ]);

        $venta = $this->crearPedido();

        $this->post($this->urlPagar($venta))
            ->assertOk()
            ->assertSee('PAGOSYA-SANDBOX:abc:NON_PAYABLE')
            ->assertSee('El QR del sandbox no es pagable.')
            ->assertDontSee('No pudimos iniciar el pago');

        $this->assertDatabaseHas('pagos', [
            'venta_id' => $venta->id,
            'estado' => 'Pendiente',
            'referencia' => '234a0fa5-c114-4c80-83f6-6dbe1d3375a1',
            'proveedor' => 'pagosya',
        ]);

        // El QR no acredita nada: el pedido sigue Pendiente hasta el webhook.
        $this->assertSame('Pendiente', $venta->fresh()->estado);
    }

    public function test_el_checkout_con_imagen_qr_muestra_la_imagen(): void
    {
        $imagen = 'data:image/png;base64,iVBORw0KGgo=';

        Http::fake([
            self::URL_SANDBOX => Http::response([
                'checkout_id' => 'chk_qr',
                'status' => 'pending',
                'qr' => ['data_url' => $imagen],
            ], 201),
        ]);

        $this->post($this->urlPagar($this->crearPedido()))
            ->assertOk()
            ->assertSee($imagen, false);
    }

    public function test_en_produccion_con_qr_se_paga_dentro_de_la_tienda(): void
    {
        config(['pagos.pagosya.ambiente' => 'produccion']);

        $imagen = 'data:image/png;base64,iVBORw0KGgo=';

        Http::fake([
            self::URL_PROD => Http::response([
                'checkout_id' => 'chk_prod_qr',
                'checkout_url' => 'https://checkout.pagosya.test/chk_prod_qr',
                'status_url' => 'https://api.pagosya.test/functions/v1/get-checkout-status',
                'status' => 'pending',
                'qr' => ['data_url' => $imagen],
            ], 201),
        ]);

        $venta = $this->crearPedido();

        // Aunque el proveedor ofrezca su página, el comprador paga sin salir del catálogo.
        $this->post($this->urlPagar($venta))
            ->assertOk()
            ->assertSee($imagen, false)
            ->assertSee('Ya pagué, consultar estado')
            ->assertDontSee('No pudimos iniciar el pago');

        $this->assertDatabaseHas('pagos', [
            'venta_id' => $venta->id,
            'estado' => 'Pendiente',
            'referencia' => 'chk_prod_qr',
            'proveedor' => 'pagosya',
        ]);

        $this->assertSame('Pendiente', $venta->fresh()->estado);
    }

    public function test_con_tarjeta_elegida_se_redirige_al_proveedor_aunque_haya_qr(): void
    {
        config([
            'pagos.pagosya.ambiente' => 'produccion',
            'pagos.tarjeta_habilitada' => true,
        ]);

        Http::fake([
            self::URL_PROD => Http::response([
                'checkout_id' => 'chk_tarjeta',
                'checkout_url' => 'https://checkout.pagosya.test/chk_tarjeta',
                'status' => 'pending',
                'qr' => ['data_url' => 'data:image/png;base64,iVBORw0KGgo='],
            ], 201),
        ]);

        $venta = $this->crearPedido();

        $this->post($this->urlPagar($venta), ['metodo' => 'tarjeta'])
            ->assertRedirect('https://checkout.pagosya.test/chk_tarjeta');

        $this->assertDatabaseHas('pagos', [
            'venta_id' => $venta->id,
            'estado' => 'Pendiente',
            'metodo' => 'Tarjeta',
            'referencia' => 'chk_tarjeta',
        ]);
    }

    public function test_el_qr_muestra_y_guarda_la_hora_de_vencimiento(): void
    {
        config(['pagos.pagosya.ambiente' => 'produccion']);

        $imagen = 'data:image/png;base64,iVBORw0KGgo=';
        $vence = '2026-12-13T20:35:00.000Z';

        Http::fake([
            self::URL_PROD => Http::response([
                'checkout_id' => 'chk_vence',
                'status' => 'pending',
                'expires_at' => $vence,
                'qr' => ['data_url' => $imagen],
            ], 201),
        ]);

        $venta = $this->crearPedido();

        $this->post($this->urlPagar($venta))
            ->assertOk()
            ->assertSee($imagen, false)
            ->assertSee('El código vence a las');

        $pago = $venta->fresh()->pagos()->firstOrFail();

        $this->assertNotNull($pago->expira_en);
        $this->assertTrue($pago->expira_en->equalTo(Carbon::parse($vence)));
    }

    public function test_no_crea_otro_checkout_si_el_anterior_ya_se_completo(): void
    {
        $venta = $this->crearPedido();
        $this->registrarPago($venta, 'chk_previo');

        Http::fake([
            self::URL_ESTADO.'*' => Http::response([
                'checkout_id' => 'chk_previo',
                'status' => 'completed',
                'amount' => 100,
                'currency' => 'BOB',
            ]),
        ]);

        $this->post($this->urlPagar($venta))
            ->assertOk()
            ->assertSee('no hace falta pagar de nuevo')
            ->assertDontSee('No pudimos iniciar el pago');

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'create-checkout'));

        $this->assertSame('chk_previo', $venta->fresh()->pagos()->firstOrFail()->referencia);
        $this->assertSame('Pendiente', $venta->fresh()->estado);
    }

    public function test_reutiliza_el_mismo_checkout_si_el_anterior_sigue_vigente(): void
    {
        $venta = $this->crearPedido();
        $this->registrarPago($venta, 'chk_vivo');

        Http::fake([
            self::URL_ESTADO.'*' => Http::response([
                'checkout_id' => 'chk_vivo',
                'status' => 'pending',
                'amount' => 100,
                'currency' => 'BOB',
            ]),
            self::URL_SANDBOX => Http::response([
                'checkout_id' => 'chk_vivo',
                'status' => 'pending',
                'qr_code' => 'PAGOSYA-SANDBOX:abc:NON_PAYABLE',
            ], 201),
        ]);

        $this->post($this->urlPagar($venta))
            ->assertOk()
            ->assertSee('PAGOSYA-SANDBOX:abc:NON_PAYABLE');

        // El POST de respaldo lleva el mismo order_id: no hay un segundo cobro.
        Http::assertSent(fn (Request $request): bool => $request->url() === self::URL_SANDBOX
            && $request['order_id'] === ReferenciaPedido::para($venta->id));

        $this->assertDatabaseCount('pagos', 1);
        $this->assertSame('chk_vivo', $venta->fresh()->pagos()->firstOrFail()->referencia);
    }

    public function test_emite_un_checkout_nuevo_si_el_anterior_vencio(): void
    {
        $venta = $this->crearPedido();
        $this->registrarPago($venta, 'chk_vencido');

        Http::fake([
            self::URL_ESTADO.'*' => Http::response([
                'checkout_id' => 'chk_vencido',
                'status' => 'expired',
            ]),
            self::URL_SANDBOX => Http::response([
                'checkout_id' => 'chk_nuevo',
                'status' => 'pending',
                'qr_code' => 'PAGOSYA-SANDBOX:nuevo:NON_PAYABLE',
            ], 201),
        ]);

        $this->post($this->urlPagar($venta))
            ->assertOk()
            ->assertSee('PAGOSYA-SANDBOX:nuevo:NON_PAYABLE');

        $this->assertDatabaseCount('pagos', 1);
        $this->assertSame('chk_nuevo', $venta->fresh()->pagos()->firstOrFail()->referencia);
    }

    public function test_un_order_id_duplicado_avisa_al_comprador(): void
    {
        Http::fake([
            self::URL_SANDBOX => Http::response(['error' => 'DUPLICATE_ORDER_ID'], 409),
        ]);

        $this->post($this->urlPagar($this->crearPedido()))
            ->assertOk()
            ->assertSee('Ya hay un cobro abierto para este pedido');
    }

    public function test_un_checkout_sin_url_ni_qr_no_se_acepta(): void
    {
        Http::fake([
            self::URL_SANDBOX => Http::response(['checkout_id' => 'chk_vacio', 'status' => 'pending'], 201),
        ]);

        $venta = $this->crearPedido();

        $this->post($this->urlPagar($venta))
            ->assertOk()
            ->assertSee('No pudimos iniciar el pago');

        $this->assertDatabaseCount('pagos', 0);
        $this->assertSame('Pendiente', $venta->fresh()->estado);
    }

    public function test_sin_api_key_no_redirige_y_avisa_al_comprador(): void
    {
        config(['pagos.pagosya.api_key' => '']);
        Http::fake();

        $venta = $this->crearPedido();

        $this->post($this->urlPagar($venta))
            ->assertOk()
            ->assertSee('El pago en línea no está disponible');

        Http::assertNothingSent();
        $this->assertSame('Pendiente', $venta->fresh()->estado);
    }

    public function test_si_el_proveedor_falla_no_redirige_ni_acredita(): void
    {
        Http::fake([
            self::URL_SANDBOX => Http::response(['error' => 'BILLING_STATUS_UNAVAILABLE'], 503),
        ]);

        $venta = $this->crearPedido();

        $this->post($this->urlPagar($venta))
            ->assertOk()
            ->assertSee('No pudimos iniciar el pago');

        $this->assertSame('Pendiente', $venta->fresh()->estado);
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_en_produccion_la_pantalla_no_muestra_el_aviso_de_simulacion(): void
    {
        $venta = $this->crearPedido();

        $this->get($this->urlForm($venta))
            ->assertOk()
            ->assertSee('QR')
            ->assertSee('Tarjeta crédito / débito')
            ->assertSee('No disponible')
            ->assertDontSee('Modo simulación');
    }

    public function test_el_boton_de_tarjeta_queda_habilitado_si_el_cobro_funciona(): void
    {
        config(['pagos.tarjeta_habilitada' => true]);

        $venta = $this->crearPedido();

        $this->get($this->urlForm($venta))
            ->assertOk()
            ->assertSee('Tarjeta crédito / débito')
            ->assertDontSee('No disponible');
    }

    public function test_sin_cobro_con_tarjeta_el_post_de_tarjeta_muestra_el_qr(): void
    {
        config(['pagos.pagosya.ambiente' => 'produccion']);

        Http::fake([
            self::URL_PROD => Http::response([
                'checkout_id' => 'chk_sin_tarjeta',
                'checkout_url' => 'https://checkout.pagosya.test/chk_sin_tarjeta',
                'status' => 'pending',
                'qr' => ['data_url' => 'data:image/png;base64,iVBORw0KGgo='],
            ], 201),
        ]);

        $venta = $this->crearPedido();

        $this->post($this->urlPagar($venta), ['metodo' => 'tarjeta'])
            ->assertOk()
            ->assertSee('data:image/png;base64,iVBORw0KGgo=', false);

        $this->assertDatabaseHas('pagos', [
            'venta_id' => $venta->id,
            'metodo' => 'QR',
        ]);
    }

    public function test_en_sandbox_el_reintento_avisa_que_es_un_pago_de_prueba(): void
    {
        // El sandbox rechaza la consulta de estado con 401: el botón de pago no
        // debe hablar de un cobro abierto sin confirmar, porque no hay cobro.
        Http::fake([
            self::URL_ESTADO.'*' => Http::response(['error' => 'Unauthorized'], 401),
        ]);

        $venta = $this->crearPedido();
        $this->registrarPago($venta, 'chk_abierto');

        $this->post($this->urlPagar($venta))
            ->assertOk()
            ->assertSee('Este es un pago de prueba')
            ->assertSee('el sandbox de la pasarela no confirma cobros')
            ->assertDontSee('Ya hay un cobro abierto');
    }

    public function test_un_proveedor_distinto_en_produccion_responde_404(): void
    {
        config(['pagos.proveedor' => 'libelula']);

        $venta = $this->crearPedido();

        $this->get($this->urlForm($venta))->assertNotFound();
        $this->post($this->urlPagar($venta))->assertNotFound();
    }

    private function urlPagar(Venta $venta): string
    {
        return route('pedido.pagar', [
            'venta' => $venta->id,
            'token' => $venta->token_confirmacion,
        ]);
    }

    private function urlForm(Venta $venta): string
    {
        return route('pedido.pagar.form', [
            'venta' => $venta->id,
            'token' => $venta->token_confirmacion,
        ]);
    }

    private function registrarPago(Venta $venta, string $checkoutId): void
    {
        Pago::create([
            'venta_id' => $venta->id,
            'monto' => $venta->total,
            'metodo' => 'QR',
            'estado' => 'Pendiente',
            'referencia' => $checkoutId,
            'proveedor' => 'pagosya',
        ]);
    }

    private function crearPedido(): Venta
    {
        return Venta::create([
            'fecha' => now(),
            'total' => 100,
            'descuento' => 0,
            'descuento_porcentaje' => 0,
            'puntos_canjeados' => 0,
            'estado' => 'Pendiente',
            'origen' => 'web',
            'token_confirmacion' => bin2hex(random_bytes(24)),
        ]);
    }
}
