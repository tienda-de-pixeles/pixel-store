<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Cobro con QR del mostrador (POS) contra la pasarela.
 *
 * La venta todavía no existe: el QR se genera por el monto a cobrar y el cajero
 * confirma la venta cuando el cliente muestra el pago. El QR vale 5 minutos.
 */
class VentaQrPosTest extends TestCase
{
    use DatabaseTransactions;

    private const URL_SANDBOX = 'https://sandbox.pagosya.test/functions/v1/sandbox-create-checkout';

    private User $vendedor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->vendedor = User::where('email', 'vendedor@pixelstore.com')->firstOrFail();

        config([
            'pagos.modo' => 'produccion',
            'pagos.proveedor' => 'pagosya',
            'pagos.pagosya.ambiente' => 'sandbox',
            'pagos.pagosya.api_key' => 'sk_test_prueba',
            'pagos.pagosya.moneda' => 'BOB',
            'pagos.pagosya.urls.sandbox' => self::URL_SANDBOX,
        ]);
    }

    public function test_el_pos_genera_un_qr_de_sandbox_por_el_monto_a_cobrar(): void
    {
        Http::fake([
            self::URL_SANDBOX => Http::response([
                'checkout_id' => 'chk_pos_1',
                'qr_code' => 'QR-FICTICIO-SANDBOX',
                'expires_at' => now()->addHours(2)->toIso8601String(),
                'warning' => 'QR ficticio no pagable.',
            ], 201),
        ]);

        $respuesta = $this->actingAs($this->vendedor)
            ->postJson(route('admin.ventas.qr'), ['monto' => 320, 'operacion_id' => 'pos-abc']);

        $respuesta->assertCreated()
            ->assertJsonPath('checkout_id', 'chk_pos_1')
            ->assertJsonPath('qr.codigo', 'QR-FICTICIO-SANDBOX')
            ->assertJsonPath('sandbox', true);

        // El QR vale 5 minutos aunque el proveedor informe dos horas.
        $this->assertSame(now()->addMinutes(5)->format('H:i'), $respuesta->json('vence_en'));

        Http::assertSent(fn ($request) => (float) $request['amount'] === 320.0
            && $request['currency'] === 'BOB'
            && str_starts_with((string) $request['order_id'], 'pixel-pos-')
            && (int) $request['expiration_minutes'] === 5);
    }

    public function test_sin_pasarela_configurada_el_qr_del_pos_responde_422(): void
    {
        Http::fake();

        config(['pagos.proveedor' => null]);

        $this->actingAs($this->vendedor)
            ->postJson(route('admin.ventas.qr'), ['monto' => 100])
            ->assertStatus(422)
            ->assertJsonPath('code', 'qr_no_disponible');

        Http::assertNothingSent();
    }

    public function test_el_pos_ya_no_acepta_transferencia_ni_otro(): void
    {
        $respuesta = $this->actingAs($this->vendedor)->postJson(route('admin.ventas.store'), [
            'items' => [],
            'pagos' => [['metodo' => 'Transferencia', 'monto' => 100]],
        ]);

        $respuesta->assertStatus(422);
        $this->assertArrayHasKey('errors', $respuesta->json());
        $this->assertArrayHasKey('pagos.0.metodo', $respuesta->json('errors'));
    }
}
