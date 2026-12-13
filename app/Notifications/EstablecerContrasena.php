<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo que llega justo después de confirmar el correo de la cuenta.
 * Invita al usuario a elegir su contraseña, en español y con el estilo de Pixel Store.
 */
class EstablecerContrasena extends Notification
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Tu correo está confirmado — Elegí tu contraseña')
            ->view('emails.establecer-contrasena', [
                'nombre' => (string) ($notifiable->name ?? ''),
                'url' => $this->urlEstablecer($notifiable),
                'minutos' => $this->minutos(),
            ]);
    }

    /**
     * URL del formulario de contraseña nueva, con el token y el correo.
     */
    private function urlEstablecer(object $notifiable): string
    {
        return url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));
    }

    private function minutos(): int
    {
        $broker = config('auth.defaults.passwords');

        return (int) config("auth.passwords.{$broker}.expire", 60);
    }
}
