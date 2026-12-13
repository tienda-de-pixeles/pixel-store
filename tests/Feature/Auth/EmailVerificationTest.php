<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\EstablecerContrasena;
use App\Notifications\VerificarEmail;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_reenvio_de_verificacion_usa_el_correo_en_espanol(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create(['name' => 'Ana Perez']);

        $this->actingAs($user)->post('/email/verification-notification')->assertRedirect();

        Notification::assertSentTo($user, VerificarEmail::class, function ($notification) use ($user) {
            $mail = $notification->toMail($user);
            $html = $mail->render();

            return $mail->subject === 'Confirmá tu correo — Pixel Store'
                && str_contains($html, 'Confirmá tu correo')
                && str_contains($html, 'Pixel Store')
                && str_contains($html, 'Ana Perez');
        });
    }

    public function test_al_verificar_el_correo_llega_el_enlace_para_elegir_contrasena(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create(['name' => 'Ana Perez']);

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $this->actingAs($user)->get($verificationUrl);

        Notification::assertSentTo($user, EstablecerContrasena::class, function ($notification) use ($user) {
            $mail = $notification->toMail($user);
            $html = $mail->render();

            return $mail->subject === 'Tu correo está confirmado — Elegí tu contraseña'
                && str_contains($html, 'Tu correo está confirmado')
                && str_contains($html, 'Pixel Store')
                && str_contains($html, 'Ana Perez')
                && str_contains($html, '/reset-password/'.$notification->token);
        });
    }

    public function test_email_verification_screen_can_be_rendered(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertStatus(200);
    }

    public function test_email_can_be_verified(): void
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
    }

    public function test_email_is_not_verified_with_invalid_hash(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')]
        );

        $this->actingAs($user)->get($verificationUrl);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
