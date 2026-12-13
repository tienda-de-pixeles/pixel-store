<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Correo de verificación de la cuenta, en español y con el estilo de Pixel Store.
 * Reemplaza al aviso por defecto de Laravel (que sale en inglés).
 */
class VerificarEmail extends Notification
{
    use Queueable;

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
            ->subject('Confirmá tu correo — Pixel Store')
            ->view('emails.verificar-email', [
                'nombre' => (string) ($notifiable->name ?? ''),
                'url' => $this->urlVerificacion($notifiable),
                'minutos' => $this->minutos(),
            ]);
    }

    /**
     * URL firmada y temporal que confirma el correo de la cuenta.
     */
    private function urlVerificacion(object $notifiable): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes($this->minutos()),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ],
        );
    }

    private function minutos(): int
    {
        return (int) config('auth.verification.expire', 60);
    }
}
