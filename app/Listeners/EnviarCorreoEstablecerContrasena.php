<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use App\Notifications\EstablecerContrasena;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Password;

class EnviarCorreoEstablecerContrasena
{
    /**
     * Apenas el usuario confirma su correo, le llega un enlace para
     * elegir su contraseña. Si el envío falla, no se rompe la verificación.
     */
    public function handle(Verified $event): void
    {
        try {
            $user = $event->user;

            if (! $user instanceof User) {
                return;
            }

            $broker = Password::broker();
            $broker->deleteToken($user);
            $token = $broker->createToken($user);

            $user->notify(new EstablecerContrasena($token));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
