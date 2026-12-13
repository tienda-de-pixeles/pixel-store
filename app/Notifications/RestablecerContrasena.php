<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo para restablecer la contraseña, en español y con el estilo de Pixel Store.
 * Reemplaza al aviso por defecto de Laravel (que sale en inglés).
 */
class RestablecerContrasena extends Notification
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
            ->subject('Restablecé tu contraseña — Pixel Store')
            ->view('emails.restablecer-contrasena', [
                'nombre' => (string) ($notifiable->name ?? ''),
                'url' => $this->urlRestablecer($notifiable),
                'minutos' => $this->minutos(),
            ]);
    }

    /**
     * URL del formulario de contraseña nueva, con el token y el correo.
     */
    private function urlRestablecer(object $notifiable): string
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
