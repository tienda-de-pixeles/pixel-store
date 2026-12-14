<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Vigencia de los pedidos web
    |--------------------------------------------------------------------------
    |
    | Un pedido del catálogo público se mantiene `Pendiente` y con el stock
    | reservado durante estas horas. Pasado ese plazo, `pedidos:expirar` lo
    | cancela, devuelve el stock y avisa al comprador por correo.
    |
    */

    'vigencia_horas' => (int) env('PEDIDOS_VIGENCIA_HORAS', 12),

    /*
    |--------------------------------------------------------------------------
    | Recordatorio antes del vencimiento
    |--------------------------------------------------------------------------
    |
    | `pedidos:recordar` avisa al comprador esta cantidad de horas antes de que
    | venza el pedido, una sola vez por pedido (`recordatorio_enviado_en`).
    |
    */

    'aviso_horas' => (int) env('PEDIDOS_AVISO_HORAS', 6),

];
