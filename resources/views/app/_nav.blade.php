@php
    $yo = auth()->user();
    $limitado = $yo->limitadoPorEmpresa();
    $marca = $marca ?? null;
    $items = [
        ['ruta' => 'app.inicio', 'icono' => 'dashboard', 'texto' => 'Inicio'],
        ['ruta' => 'app.pos', 'icono' => 'point_of_sale', 'texto' => 'Punto de venta', 'activa' => 'app.pos*'],
        ['ruta' => 'app.ventas', 'icono' => 'receipt_long', 'texto' => 'Ventas', 'activa' => 'app.ventas*'],
        ['ruta' => 'app.compras', 'activa' => 'app.compras*', 'icono' => 'shopping_cart', 'texto' => 'Compras'],
        ['ruta' => 'app.clientes', 'icono' => 'group', 'texto' => 'Clientes'],
        ['ruta' => 'app.productos', 'icono' => 'inventory_2', 'texto' => 'Productos'],
        ['ruta' => 'app.almacen', 'icono' => 'warehouse', 'texto' => 'Almacén'],
        ['ruta' => 'app.empresas', 'icono' => 'apartment', 'texto' => 'Empresas', 'activa' => 'app.empresas*'],
        ['ruta' => 'app.equipo', 'icono' => 'manage_accounts', 'texto' => 'Equipo'],
        ['ruta' => 'app.plan', 'icono' => 'workspace_premium', 'texto' => 'Plan y pagos'],
    ];
    // El menú solo evita enlaces muertos: cada ruta vuelve a revisar el permiso.
    $ocultas = array_filter([
        'app.pos' => ! $yo->empresasAccesibles()->whereIn('empresas.id', $yo->idsConPermiso('vender'))->whereNotNull('pos_tipo')->where('pos_tipo', '!=', 'ninguno')->exists(),
        'app.almacen' => ! $yo->empresasAccesibles()->whereIn('empresas.id', $yo->idsConPermiso('productos'))->whereNotNull('pos_tipo')->where('pos_tipo', '!=', 'ninguno')->exists(),
        'app.plan' => $limitado,
        'app.equipo' => $limitado && $yo->idsConPermiso('equipo') === [],
        'app.empresas' => $limitado && $yo->idsConPermiso('ver_config') === [],
    ]);
    $items = array_filter($items, fn ($i) => ! isset($ocultas[$i['ruta']]));
    $proximos = [];
@endphp
<nav class="bg-white rounded-2xl border border-byt-line p-3 space-y-1 text-sm">
    @if ($marca?->logo_path)
        <img src="{{ $marca->logoUrl() }}" alt="{{ $marca->nombreVisible() }}" class="max-h-16 max-w-full object-contain px-3 pt-2 pb-1">
    @endif
    <p class="px-3 pt-1 pb-2 text-xs font-semibold text-byt-grey uppercase tracking-wide truncate">{{ $marca?->nombreVisible() ?? ($limitado ? 'Mis empresas' : $cuenta->nombre) }}</p>
    @foreach ($items as $i)
        <a href="{{ route($i['ruta']) }}"
           class="flex items-center gap-2 px-3 py-2 rounded-xl {{ request()->routeIs($i['activa'] ?? $i['ruta']) ? 'bg-byt-mist text-byt-navy font-semibold' : 'text-on-surface hover:bg-byt-mist' }}">
            <span class="material-symbols-outlined text-[20px]">{{ $i['icono'] }}</span>{{ $i['texto'] }}
        </a>
    @endforeach
    @foreach ($proximos as $i)
        <span class="flex items-center gap-2 px-3 py-2 rounded-xl text-byt-grey/70 cursor-not-allowed" title="Próximamente">
            <span class="material-symbols-outlined text-[20px]">{{ $i['icono'] }}</span>{{ $i['texto'] }}
            <span class="ml-auto text-[10px] uppercase">Pronto</span>
        </span>
    @endforeach
    <form method="POST" action="{{ route('cliente.logout') }}" class="pt-2 border-t border-byt-line mt-2">
        @csrf
        <button class="flex items-center gap-2 px-3 py-2 rounded-xl text-on-surface hover:bg-byt-mist w-full text-left">
            <span class="material-symbols-outlined text-[20px]">logout</span>Salir
        </button>
    </form>
</nav>
