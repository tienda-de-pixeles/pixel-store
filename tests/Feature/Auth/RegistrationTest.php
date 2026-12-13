<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El alta de cuentas es solo desde Admin: no hay registro público.
 *
 * Cualquier usuario que se cree a sí mismo podría entrar al panel sin pasar
 * por un admin, así que las dos rutas quedan fuera del sistema.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_formulario_de_registro_publico_no_existe(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_no_se_puede_crear_una_cuenta_desde_el_publico(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertNotFound();

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }
}
