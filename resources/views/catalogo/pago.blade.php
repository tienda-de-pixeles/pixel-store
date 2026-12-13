@extends('layouts.public')

@section('robots', 'noindex, nofollow')

@section('title', 'Pagar pedido')

@section('content')
@php
    $numero = str_pad((string) $venta->id, 6, '0', STR_PAD_LEFT);
    $pendiente = $venta->estado === 'Pendiente';
    // La pasarela dice qué cobra: PagosYa cobra QR y Stripe cobra tarjeta.
    $tieneQr = $pasarela->metodo() === 'QR';
    // El botón de tarjeta se ve siempre, pero solo se puede elegir si el cobro
    // funciona (`config/pagos.php`). Si no, muestra la nota «No disponible».
    $tarjetaCobrable = ! $tieneQr || (bool) config('pagos.tarjeta_habilitada');
@endphp

<div class="mx-auto max-w-2xl space-y-6">

    @if ($simulado)
        <div class="rounded-obsidian-xl border border-amber-500/25 bg-amber-500/10 p-4">
            <p class="font-label-sm text-label-sm uppercase tracking-[0.18em] text-amber-300">Modo simulación</p>
            <p class="mt-1 font-body-sm text-body-sm text-amber-200/90">
                Esto no cobra dinero real: es una pasarela de prueba para validar el flujo.
                El cobro real lo procesa {{ $pasarela->nombre() }} cuando la tienda está en producción.
            </p>
        </div>
    @endif

    <div class="rounded-obsidian-xl border border-outline-variant/30 bg-surface-container-lowest/60 p-6 backdrop-blur-xl">
        <p class="font-label-sm text-label-sm uppercase tracking-[0.18em] text-outline">Pedido</p>
        <h1 class="mt-1 font-headline-md text-headline-md text-on-surface">#{{ $numero }}</h1>

        <p class="mt-3 font-body-md text-body-md text-on-surface-variant">
            Total a pagar:
            <span class="font-headline-sm text-headline-sm tabular-nums text-on-surface">
                {{ \App\Support\Dinero::formatear((float) $venta->total) }}
            </span>
        </p>

        <ul class="mt-4 space-y-1 font-body-sm text-body-sm text-on-surface-variant">
            @foreach ($venta->detalles as $detalle)
                <li class="flex justify-between gap-4">
                    <span>{{ $detalle->producto?->nombre ?? 'Producto' }} × {{ $detalle->cantidad }}</span>
                    <span class="tabular-nums">{{ \App\Support\Dinero::formatear((float) $detalle->precio_unitario * $detalle->cantidad) }}</span>
                </li>
            @endforeach
        </ul>

        @if ($pendiente)
            <form method="POST" action="{{ route('pedido.pagar', ['venta' => $venta->id, 'token' => $token]) }}" class="mt-6">
                @csrf

                <fieldset>
                    <legend class="font-label-sm text-label-sm uppercase tracking-[0.18em] text-outline">
                        {{ $tieneQr ? 'Elegí cómo pagar' : 'Cómo pagar' }}
                    </legend>

                    <div class="mt-3 grid grid-cols-1 gap-3 {{ $tieneQr ? 'sm:grid-cols-2' : '' }}">
                        <button type="submit" name="metodo" value="tarjeta"
                                @disabled(! $tarjetaCobrable)
                                class="flex flex-col items-center justify-center gap-1 rounded-obsidian-lg border px-4 py-3.5 text-center transition {{ $tarjetaCobrable
                                    ? 'border-outline-variant/40 bg-surface-container-low hover:border-primary-container/60 hover:bg-primary-container/[0.06] focus:outline-hidden focus-visible:ring-2 focus-visible:ring-primary-container/60'
                                    : 'cursor-not-allowed border-outline-variant/25 bg-transparent' }}">
                            <span class="font-label-md text-label-md uppercase tracking-[0.14em] {{ $tarjetaCobrable ? 'text-on-surface' : 'text-outline' }}">Tarjeta crédito / débito</span>
                            @unless ($tarjetaCobrable)
                                <span class="font-label-sm text-label-sm uppercase tracking-[0.14em] text-outline">No disponible</span>
                            @endunless
                        </button>

                        @if ($tieneQr)
                            <button type="submit" name="metodo" value="qr"
                                    class="flex flex-col items-center justify-center gap-1 rounded-obsidian-lg border border-outline-variant/40 bg-surface-container-low px-4 py-3.5 text-center transition hover:border-primary-container/60 hover:bg-primary-container/[0.06] focus:outline-hidden focus-visible:ring-2 focus-visible:ring-primary-container/60">
                                <span class="font-label-md text-label-md uppercase tracking-[0.14em] text-on-surface">QR</span>
                            </button>
                        @endif
                    </div>
                </fieldset>

                @if ($simulado)
                    <p class="mt-3 text-center font-body-sm text-body-sm text-on-surface-variant">
                        En modo simulación el pago se aprueba sin cobrar dinero real.
                    </p>
                @endif
            </form>

            <p class="mt-4 text-center font-body-sm text-body-sm text-on-surface-variant">
                ¿Ya transferiste?
                <a href="{{ route('pedido.comprobante.form', ['venta' => $venta->id, 'token' => $token]) }}"
                   class="text-secondary transition hover:text-on-surface">Subí el comprobante</a>.
            </p>
        @else
            <p class="mt-6 rounded-obsidian-lg border border-emerald-500/25 bg-emerald-500/10 px-4 py-3 font-body-sm text-body-sm text-emerald-300">
                Este pedido ya está {{ mb_strtolower($venta->estado) }}. No hace falta pagarlo de nuevo.
            </p>
        @endif
    </div>

    <a href="{{ route('catalogo.index') }}" class="inline-block font-body-sm text-body-sm text-secondary transition hover:text-on-surface">
        ← Volver al catálogo
    </a>
</div>
@endsection
