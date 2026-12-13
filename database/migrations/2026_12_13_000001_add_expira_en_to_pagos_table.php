<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vencimiento del checkout QR en `pagos`.
 *
 * PagosYa devuelve `expires_at` al crear el checkout (5 minutos en producción).
 * Se guarda para mostrarlo en la pantalla del QR: el comprador tiene que saber
 * hasta cuándo sirve el código antes de escanearlo. Es también la señal para no
 * reutilizar un intento ya vencido.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pagos', 'expira_en')) {
            Schema::table('pagos', function (Blueprint $table) {
                $table->timestamp('expira_en')->nullable()->after('estado_externo');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pagos', 'expira_en')) {
            Schema::table('pagos', function (Blueprint $table) {
                $table->dropColumn('expira_en');
            });
        }
    }
};
