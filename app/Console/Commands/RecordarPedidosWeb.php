<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Venta;
use App\Services\NotificacionPedidoService;
use Illuminate\Console\Command;

/**
 * Recordatorio de pedidos web por vencer (T11).
 *
 * `pedidos:expirar` cancela los pendientes a las 12 h. Este comando avisa 6 h
 * antes (a las 6 h de antigüedad) y marca `recordatorio_enviado_en` para no
 * repetir el correo en la siguiente pasada del scheduler.
 */
class RecordarPedidosWeb extends Command
{
    protected $signature = 'pedidos:recordar
                            {--vigencia= : Horas que un pedido sigue vigente antes de vencer (por defecto config pedidos.vigencia_horas)}
                            {--aviso= : Horas antes del vencimiento en que se avisa (por defecto config pedidos.aviso_horas)}
                            {--dry-run : Muestra qué pedidos se avisarían sin enviar nada}';

    protected $description = 'Avisa por correo los pedidos web que están por vencer.';

    public function handle(NotificacionPedidoService $notificaciones): int
    {
        $vigencia = max(1, (int) ($this->option('vigencia') ?: config('pedidos.vigencia_horas', 12)));
        $aviso = max(1, min($vigencia, (int) ($this->option('aviso') ?: config('pedidos.aviso_horas', 6))));

        $desde = now()->subHours($vigencia);
        $hasta = now()->subHours($vigencia - $aviso);

        $pedidos = Venta::query()
            ->with('cliente')
            ->where('origen', 'web')
            ->where('estado', 'Pendiente')
            ->whereNull('recordatorio_enviado_en')
            ->where('created_at', '>', $desde)
            ->where('created_at', '<=', $hasta)
            ->orderBy('id')
            ->get();

        if ($pedidos->isEmpty()) {
            $this->info('Sin pedidos web por vencer.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            foreach ($pedidos as $venta) {
                $this->line("#{$venta->id} · {$venta->created_at->format('d/m/Y H:i')} · {$venta->cliente?->email}");
            }

            $this->info("Se avisarían {$pedidos->count()} pedido(s).");

            return self::SUCCESS;
        }

        $enviados = 0;

        foreach ($pedidos as $venta) {
            if (! $notificaciones->pedidoPorVencer($venta, $aviso)) {
                $this->warn("No se pudo avisar el pedido #{$venta->id}: se reintenta en la próxima pasada.");

                continue;
            }

            // La marca va después del envío: si el correo falla, el próximo
            // ciclo lo reintenta en vez de perder el aviso.
            $venta->forceFill(['recordatorio_enviado_en' => now()])->save();
            $enviados++;
        }

        $this->info("✅ {$enviados} recordatorio(s) enviados.");

        return self::SUCCESS;
    }
}
