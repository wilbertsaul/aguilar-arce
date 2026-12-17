<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Empresas</h1>
                <p class="text-sm text-byt-grey">Cada empresa es un RUC que emite comprobantes con su certificado y su clave SOL.</p>
            </div>
            @if ($esDueno && ! $bloqueo && ! $mostrarFormulario)
                <button type="button" wire:click="abrir" class="btn-byt">Agregar empresa</button>
            @endif
        </div>
        @if ($bloqueo && $esDueno)
            <p class="mt-4 text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3">{{ $bloqueo }}
                <a href="{{ route('app.plan') }}" class="underline">Ver planes</a></p>
        @endif

        @if ($mostrarFormulario)
            <div class="mt-6 border-t border-byt-line pt-6 space-y-4 max-w-xl">
                <div>
                    <label class="byt-label" for="ruc">RUC</label>
                    <div class="flex gap-2">
                        <input id="ruc" wire:model.live.debounce.400ms="ruc" class="byt-input" inputmode="numeric" maxlength="11" placeholder="20xxxxxxxxx">
                        <button type="button" wire:click="consultar" wire:loading.attr="disabled" class="btn-byt-outline whitespace-nowrap">
                            <span wire:loading.remove wire:target="consultar">Consultar SUNAT</span>
                            <span wire:loading wire:target="consultar">Consultando…</span>
                        </button>
                    </div>
                    @error('ruc') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    <p class="text-xs text-byt-grey mt-1">La consulta usa 1 de tus consultas DNI/RUC del mes (gratis si el RUC ya fue consultado).</p>
                </div>

                @if ($mensaje)
                    <p class="text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3">{{ $mensaje }}</p>
                @endif

                @if ($padron)
                    <div class="text-sm bg-byt-mist rounded-xl p-3 space-y-1">
                        <p><strong>Estado:</strong> {{ $padron['estado'] ?? '—' }} · <strong>Condición:</strong> {{ $padron['condicion'] ?? '—' }}</p>
                        <p><strong>Domicilio:</strong> {{ $padron['direccion'] ?? '—' }}</p>
                    </div>
                @endif

                <div>
                    <label class="byt-label" for="razon_social">Razón social</label>
                    <input id="razon_social" wire:model="razon_social" class="byt-input" maxlength="200">
                    @error('razon_social') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="byt-label" for="nombre_comercial">Nombre comercial <span class="font-normal text-byt-grey">(opcional)</span></label>
                    <input id="nombre_comercial" wire:model="nombre_comercial" class="byt-input" maxlength="150">
                </div>
                <fieldset>
                    <legend class="byt-label">¿Qué punto de venta usará?</legend>
                    <div class="grid sm:grid-cols-2 gap-2">
                        @foreach (['market' => ['storefront', 'Minimarket, bodega o tienda: venta rápida con código de barras.'], 'ferreteria' => ['hardware', 'Ferretería: medidas, cotizaciones y venta por mayor.'], 'hotel' => ['hotel', 'Hotel u hostal: habitaciones, reservas y consumos por noche.'], 'ninguno' => ['receipt_long', 'Solo el facturador: boletas, facturas y compras.']] as $k => [$icono, $texto])
                            @php $bloqueado = $k !== 'ninguno' && $motivoPos; @endphp
                            <label class="flex gap-2 border border-byt-line rounded-xl p-3 text-sm {{ $bloqueado ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer has-checked:border-byt-navy has-checked:bg-byt-mist' }}">
                                <input type="radio" wire:model="pos_tipo" name="pos_tipo" value="{{ $k }}" @disabled($bloqueado) class="mt-1 accent-byt-navy">
                                <span><span class="font-semibold text-byt-navy flex items-center gap-1"><span class="material-symbols-outlined text-[18px]" aria-hidden="true">{{ $icono }}</span>{{ \App\Models\Empresa::POS[$k] }}</span>
                                    <span class="block text-xs text-byt-grey">{{ $texto }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    @if ($motivoPos)<p class="text-xs text-byt-grey mt-1">{{ $motivoPos }}</p>@endif
                    @error('pos_tipo') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </fieldset>

                <fieldset>
                    <legend class="byt-label">¿Cómo vende esta empresa?</legend>
                    <div class="grid sm:grid-cols-3 gap-2">
                        @foreach (['10' => ['Con IGV', 'Lo habitual (gravado).'], '20' => ['Exonerado', 'Por ejemplo, zonas de la Amazonía.'], '30' => ['Inafecto', 'Operaciones fuera del IGV.']] as $k => [$titulo, $texto])
                            <label class="flex gap-2 border border-byt-line rounded-xl p-3 text-sm cursor-pointer has-checked:border-byt-navy has-checked:bg-byt-mist">
                                <input type="radio" wire:model="afectacion" name="afectacion" value="{{ $k }}" class="mt-1 accent-byt-navy">
                                <span><span class="font-semibold text-byt-navy">{{ $titulo }}</span><span class="block text-xs text-byt-grey">{{ $texto }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    <p class="text-xs text-byt-grey mt-1">Se usará en los productos nuevos. Cada producto puede llevar otro. Si tienes dudas, consulta con tu contador.</p>
                    @error('afectacion') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </fieldset>

                <div>
                    <label class="byt-label" for="administrador">¿Quién la administrará?</label>
                    <select id="administrador" wire:model.live="administrador" class="byt-input">
                        <option value="yo">Yo mismo</option>
                        @if ($candidatos->isNotEmpty())<option value="equipo">Alguien de mi equipo</option>@endif
                        <option value="invitar">Invitar a otra persona por correo</option>
                    </select>
                    @if ($administrador === 'equipo')
                        <select wire:model="admin_usuario" class="byt-input mt-2" aria-label="Persona del equipo">
                            <option value="">Elige a la persona</option>
                            @foreach ($candidatos as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->email }})</option>@endforeach
                        </select>
                        @error('admin_usuario') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    @elseif ($administrador === 'invitar')
                        <input type="email" wire:model="admin_email" class="byt-input mt-2" maxlength="150" placeholder="persona@empresa.com" aria-label="Correo del administrador">
                        <p class="text-xs text-byt-grey mt-1">Recibirá un enlace para crear su clave. Solo verá esta empresa. Tú conservas el acceso.</p>
                        @error('admin_email') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    @endif
                </div>
                <div class="flex gap-2">
                    <button type="button" wire:click="crear" wire:loading.attr="disabled" class="btn-byt">Crear y configurar</button>
                    <button type="button" wire:click="$set('mostrarFormulario', false)" class="btn-byt-outline">Cancelar</button>
                </div>
            </div>
        @endif
    </div>

    @forelse ($empresas as $e)
        @php $pasos = $e->pasos(); $hechos = count(array_filter($pasos)); @endphp
        <a wire:key="empresa-{{ $e->id }}" href="{{ route('app.empresas.configurar', $e) }}"
           class="block bg-white rounded-2xl border border-byt-line p-5 hover:border-byt-navy transition-colors">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="font-semibold text-byt-navy">{{ $e->razon_social }}</p>
                    <p class="text-sm text-byt-grey">RUC {{ $e->ruc }}@if ($e->nombre_comercial) · {{ $e->nombre_comercial }}@endif @if ($e->pos_tipo !== 'ninguno') · POS {{ $e->posNombre() }}@endif</p>
                </div>
                <div class="flex items-center gap-2 text-xs font-semibold">
                    <span class="px-2.5 py-1 rounded-full {{ $e->produccion ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-700' }}">{{ $e->produccion ? 'Producción' : 'Beta' }}</span>
                    @if ($e->listaParaEmitir())
                        <span class="px-2.5 py-1 rounded-full bg-teal-100 text-teal-800">Lista para emitir</span>
                    @else
                        <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800">Configuración {{ $hechos }}/{{ count($pasos) }}</span>
                    @endif
                </div>
            </div>
        </a>
    @empty
        <p class="text-sm text-byt-grey">{{ $esDueno ? 'Aún no tienes empresas.' : 'No tienes empresas asignadas.' }}</p>
    @endforelse
</div>
