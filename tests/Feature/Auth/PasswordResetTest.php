<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\RestablecerContrasena;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, RestablecerContrasena::class);
    }

    public function test_el_correo_de_restablecer_sale_en_espanol(): void
    {
        Notification::fake();

        $user = User::factory()->create(['name' => 'Ana Perez']);

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, RestablecerContrasena::class, function ($notification) use ($user) {
            $mail = $notification->toMail($user);
            $html = $mail->render();

            return $mail->subject === 'Restablecé tu contraseña — Pixel Store'
                && str_contains($html, 'Restablecé tu contraseña')
                && str_contains($html, 'Pixel Store')
                && str_contains($html, 'Ana Perez');
        });
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, RestablecerContrasena::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, RestablecerContrasena::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }
}
