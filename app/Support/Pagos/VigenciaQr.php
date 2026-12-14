<?php

declare(strict_types=1);

namespace App\Support\Pagos;

use Carbon\Carbon;
use Throwable;

/**
 * Vigencia del QR de pago.
 *
 * El QR vale 5 minutos (`pagos.qr_vigencia_minutos`). Es un plazo distinto del
 * plazo del pedido: los pedidos web se siguen cancelando a las 12 h
 * (`pedidos.vigencia_horas`). Si el proveedor informa un vencimiento más
 * lejano, se recorta a este tope; si no informa ninguno, se usa el tope.
 */
final class VigenciaQr
{
    public static function minutos(): int
    {
        return max(1, (int) config('pagos.qr_vigencia_minutos', 5));
    }

    /**
     * Momento máximo en que el QR sigue vigente.
     */
    public static function limite(): Carbon
    {
        return now()->addMinutes(self::minutos());
    }

    /**
     * Vencimiento local a mostrar, ya recortado al tope de la tienda.
     */
    public static function desde(mixed $valor): ?Carbon
    {
        $texto = trim((string) $valor);

        if ($texto === '') {
            return self::limite();
        }

        try {
            $vence = Carbon::parse($texto)->setTimezone((string) config('app.timezone'));
        } catch (Throwable) {
            return self::limite();
        }

        return $vence->greaterThan(self::limite()) ? self::limite() : $vence;
    }
}
