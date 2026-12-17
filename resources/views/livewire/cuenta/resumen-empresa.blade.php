<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Hola, {{ auth()->user()->name }}</h1>
        <p class="text-sm text-byt-grey mt-1">{{ $empresas->isEmpty() ? 'Aún no tienes empresas asignadas. Pídelo a quien te invitó.' : 'Elige qué quieres hacer.' }}</p>
    </div>

    @foreach ($empresas as $e)
        <div wire:key="inicio-{{ $e->id }}" class="bg-white rounded-2xl border border-byt-line p-5 flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="font-semibold text-byt-navy">{{ $e->nombreVisible() }}</p>
                <p class="text-sm text-byt-grey">RUC {{ $e->ruc }} · {{ \App\Models\Empresa::ROLES[$e->mi_rol] ?? $e->mi_rol }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($e->listaParaEmitir())
                    <a href="{{ route('app.ventas.nueva', ['empresa' => $e->id]) }}" class="btn-byt">Emitir comprobante</a>
                @elseif ($e->mi_rol === 'admin')
                    <a href="{{ route('app.empresas.configurar', $e) }}" class="btn-byt">Completar configuración</a>
                @else
                    <span class="text-sm text-byt-grey self-center">La empresa aún no está lista para emitir.</span>
                @endif
                <a href="{{ route('app.ventas', ['empresa' => $e->id]) }}" class="btn-byt-outline">Ver ventas</a>
            </div>
        </div>
    @endforeach
</div>
