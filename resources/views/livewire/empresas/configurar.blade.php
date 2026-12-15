@php
    $estadoPaso = ['datos' => 'datos', 'certificado' => 'certificado', 'sol' => 'sol', 'series' => 'series'];
    $soloLectura = ! $esDueno;
@endphp
<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <a href="{{ route('app.empresas') }}" class="text-sm text-byt-grey hover:text-byt-navy">← Empresas</a>
        <div class="flex flex-wrap items-start justify-between gap-3 mt-2">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">{{ $empresa->razon_social }}</h1>
                <p class="text-sm text-byt-grey">RUC {{ $empresa->ruc }}
                    @if ($empresa->sunat_estado) · {{ $empresa->sunat_estado }} / {{ $empresa->sunat_condicion }} @endif</p>
            </div>
            <span class="px-3 py-1 rounded-full text-xs font-semibold {{ $empresa->produccion ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-700' }}">
                {{ $empresa->produccion ? 'Producción' : 'Beta (pruebas)' }}</span>
        </div>

        <div class="flex flex-wrap gap-2 mt-5 text-sm">
            @foreach (\App\Livewire\Empresas\Configurar::SECCIONES as $clave => $titulo)
                @php
                    // Obligatorias: check o círculo vacío. Opcionales (API SUNAT, WhatsApp): check solo si están configuradas.
                    $hecho = match (true) {
                        $clave === 'datos' => $pasos['datos'] && $pasos['domicilio'],
                        $clave === 'api' => $empresa->tieneApiSunat() ?: null,
                        $clave === 'whatsapp' => $empresa->whatsappVinculado() ?: null,
                        isset($estadoPaso[$clave]) => $pasos[$estadoPaso[$clave]] ?? false,
                        default => null,
                    };
                @endphp
                <button type="button" wire:click="ir('{{ $clave }}')"
                        class="px-3 py-1.5 rounded-lg border flex items-center gap-1 {{ $seccion === $clave ? 'bg-byt-navy text-white border-byt-navy' : 'border-byt-line text-byt-navy' }}">
                    @if ($hecho === true)<span class="material-symbols-outlined text-[16px]">check_circle</span>@elseif ($hecho === false)<span class="material-symbols-outlined text-[16px] opacity-60">radio_button_unchecked</span>@endif
                    {{ $titulo }}
                </button>
            @endforeach
        </div>
    </div>

    @if ($soloLectura)
        <p class="text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3">Solo el dueño de la cuenta puede cambiar la configuración.</p>
    @endif
    @if ($ok)<p class="text-sm bg-green-50 border border-green-200 text-green-800 rounded-xl p-3">{{ $ok }}</p>@endif
    @if ($error)<p class="text-sm bg-red-50 border border-red-200 text-red-700 rounded-xl p-3">{{ $error }}</p>@endif

    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <fieldset @disabled($soloLectura) class="space-y-4">

        @if ($seccion === 'datos')
            <p class="text-sm text-byt-grey">El domicilio debe coincidir con tu ficha RUC; si no, SUNAT rechaza los comprobantes.</p>
            <div class="grid sm:grid-cols-2 gap-4">
                @foreach (['razon_social' => 'Razón social', 'nombre_comercial' => 'Nombre comercial (opcional)'] as $c => $l)
                    <div><label class="byt-label">{{ $l }}</label><input wire:model="{{ $c }}" class="byt-input">
                        @error($c)<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                @endforeach
                <div class="sm:col-span-2"><label class="byt-label">Dirección fiscal</label><input wire:model="direccion" class="byt-input">
                    @error('direccion')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                @foreach (['ubigeo' => 'Ubigeo', 'departamento' => 'Departamento', 'provincia' => 'Provincia', 'distrito' => 'Distrito', 'urbanizacion' => 'Urbanización (opcional)', 'cod_establecimiento' => 'Código de establecimiento', 'email' => 'Correo (opcional)', 'telefono' => 'Teléfono (opcional)'] as $c => $l)
                    <div><label class="byt-label">{{ $l }}</label><input wire:model="{{ $c }}" class="byt-input">
                        @error($c)<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                @endforeach
            </div>
            <p class="text-xs text-byt-grey">Código de establecimiento: 0000 si emites desde el domicilio fiscal.</p>
            <button type="button" wire:click="guardarDatos" class="btn-byt">Guardar datos</button>
        @endif

        @if ($seccion === 'certificado')
            @if ($empresa->tieneCertificado())
                <div class="text-sm bg-byt-mist rounded-xl p-3">
                    <p><strong>Actual:</strong> {{ $empresa->certificado_titular }}</p>
                    <p><strong>Vence:</strong> {{ $empresa->certificado_vence_at?->format('d/m/Y') ?? '—' }}
                        @if ($empresa->certificado_prueba)<span class="ml-2 px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-xs font-semibold">De prueba (solo beta)</span>@endif</p>
                </div>
            @endif
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="byt-label">Archivo del certificado (.pfx o .p12)</label>
                    <input type="file" wire:model="archivo" accept=".pfx,.p12,.pem,.crt,.cer" class="byt-input">
                    <p wire:loading wire:target="archivo" class="text-xs text-byt-grey mt-1">Subiendo…</p>
                    @error('archivo')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="byt-label">Contraseña del certificado</label>
                    <input type="password" wire:model="certificado_clave" class="byt-input" autocomplete="new-password">
                    <p class="text-xs text-byt-grey mt-1">Solo se usa para abrir el archivo; no se guarda.</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="subirCertificado" wire:loading.attr="disabled" class="btn-byt">Guardar certificado</button>
                @unless ($empresa->produccion)
                    <button type="button" wire:click="generarCertificadoPrueba" wire:confirm="Se generará un certificado de prueba que reemplaza al actual. ¿Continuar?" class="btn-byt-outline">Usar certificado de prueba (beta)</button>
                @endunless
            </div>
            <p class="text-xs text-byt-grey">¿Aún no tienes certificado? Para probar en beta puedes usar uno de prueba; para producción necesitas el certificado digital de tu empresa (SUNAT o una entidad certificadora).</p>
        @endif

        @if ($seccion === 'sol')
            <p class="text-sm text-byt-grey">Los comprobantes, resúmenes y bajas se envían con el <strong>usuario secundario</strong>, que debe tener en SUNAT el perfil de envío de comprobantes (SEE - Del Contribuyente). El principal nunca se usa para enviar (solo para Compras). En beta puedes usar el usuario de pruebas MODDATOS sin secundario.</p>
            <div class="grid sm:grid-cols-2 gap-4">
                <div><label class="byt-label">Usuario SOL principal</label><input wire:model="sol_usuario" class="byt-input" autocomplete="off">
                    @error('sol_usuario')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                <div><label class="byt-label">Clave del principal</label><input type="password" wire:model="sol_clave" class="byt-input" autocomplete="new-password"
                        placeholder="{{ $empresa->tieneSol() ? 'Guardada · déjala vacía para conservarla' : '' }}">
                    @error('sol_clave')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                <div><label class="byt-label">Usuario secundario (envía los comprobantes)</label><input wire:model="sol2_usuario" class="byt-input" autocomplete="off">
                    @error('sol2_usuario')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                <div><label class="byt-label">Clave del secundario</label><input type="password" wire:model="sol2_clave" class="byt-input" autocomplete="new-password"
                        placeholder="{{ $empresa->tieneSolSecundario() ? 'Guardada · déjala vacía para conservarla' : '' }}">
                    @error('sol2_clave')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="guardarSol" class="btn-byt">Guardar clave SOL</button>
                @unless ($empresa->produccion)
                    <button type="button" wire:click="usarSolDePrueba" class="btn-byt-outline">Usar usuario de pruebas de SUNAT (beta)</button>
                @endunless
            </div>
        @endif

        @if ($seccion === 'api')
            <p class="text-sm text-byt-grey">Opcional. Credenciales de la API de SUNAT (SIRE) para descargar tus compras. Se generan en SUNAT Operaciones en Línea → Credenciales de API SUNAT.</p>
            <p class="text-sm">Estado: <strong>{{ $empresa->tieneApiSunat() ? 'Configurada' : 'Sin configurar' }}</strong></p>
            <div class="grid sm:grid-cols-2 gap-4">
                <div><label class="byt-label">Client ID</label><input wire:model="api_client_id" class="byt-input" autocomplete="off">
                    @error('api_client_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                <div><label class="byt-label">Client secret</label><input type="password" wire:model="api_client_secret" class="byt-input" autocomplete="new-password">
                    @error('api_client_secret')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
            </div>
            <div class="flex gap-2">
                <button type="button" wire:click="guardarApi" class="btn-byt">Guardar</button>
                @if ($empresa->tieneApiSunat())
                    <button type="button" wire:click="borrarApi" wire:confirm="¿Eliminar las credenciales de la API SUNAT?" class="btn-byt-outline">Eliminar</button>
                @endif
            </div>
        @endif

        @if ($seccion === 'series')
            <p class="text-sm text-byt-grey">Si ya emitías con otra serie, cámbiala y pon el siguiente número a usar. Las series de beta solo sirven para pruebas.</p>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-byt-grey border-b border-byt-line">
                        <tr><th class="py-2 pr-3">Ambiente</th><th class="pr-3">Tipo</th><th class="pr-3">Serie</th><th class="pr-3">Siguiente número</th><th>Activa</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($filasSeries as $s)
                            <tr wire:key="serie-{{ $s->id }}" class="border-b border-byt-line/60 {{ $s->ambiente === $empresa->ambiente() ? '' : 'opacity-60' }}">
                                <td class="py-2 pr-3">{{ $s->ambiente === 'produccion' ? 'Producción' : 'Beta' }}</td>
                                <td class="pr-3">{{ $s->tipoNombre() }}</td>
                                <td class="pr-3"><input wire:model="series.{{ $s->id }}.serie" class="byt-input !py-1 w-24 uppercase" maxlength="4">
                                    @error('series.'.$s->id.'.serie')<p class="text-xs text-red-600">{{ $message }}</p>@enderror</td>
                                <td class="pr-3"><input type="number" min="1" wire:model="series.{{ $s->id }}.siguiente" class="byt-input !py-1 w-32">
                                    @error('series.'.$s->id.'.siguiente')<p class="text-xs text-red-600">{{ $message }}</p>@enderror</td>
                                <td><input type="checkbox" wire:model="series.{{ $s->id }}.activa"></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <button type="button" wire:click="guardarSeries" class="btn-byt">Guardar series</button>
        @endif

        @if ($seccion === 'whatsapp')
            <livewire:empresas.whatsapp :empresa-id="$empresa->id" :key="'whatsapp-'.$empresa->id" />
        @endif

        @if ($seccion === 'revision')
            <ul class="text-sm space-y-1">
                @foreach (['datos' => 'Datos y RUC activo', 'domicilio' => 'Domicilio fiscal completo', 'certificado' => 'Certificado vigente', 'sol' => 'Clave SOL', 'series' => 'Series activas del ambiente'] as $k => $l)
                    <li class="flex items-center gap-2"><span class="material-symbols-outlined text-[18px] {{ $pasos[$k] ? 'text-teal-600' : 'text-red-500' }}">{{ $pasos[$k] ? 'check_circle' : 'cancel' }}</span>{{ $l }}</li>
                @endforeach
                <li class="flex items-center gap-2"><span class="material-symbols-outlined text-[18px] {{ $empresa->beta_aceptado_at ? 'text-teal-600' : 'text-byt-grey' }}">{{ $empresa->beta_aceptado_at ? 'check_circle' : 'schedule' }}</span>
                    Comprobante de prueba aceptado en beta {{ $empresa->beta_aceptado_at ? '('.$empresa->beta_aceptado_at->format('d/m/Y').')' : '(se habilita con la sección Ventas)' }}</li>
            </ul>

            <button type="button" wire:click="revisar" wire:loading.attr="disabled" class="btn-byt-outline">Revisar configuración</button>

            @if ($revision)
                <div class="rounded-xl p-4 text-sm {{ $revision['ok'] ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200' }}">
                    <p class="font-semibold">{{ $revision['mensaje'] }}</p>
                    @foreach (['errores' => 'text-red-700', 'avisos' => 'text-amber-800', 'detalles' => 'text-byt-grey'] as $k => $color)
                        @if ($revision[$k])
                            <ul class="mt-2 list-disc pl-5 {{ $color }}">@foreach ($revision[$k] as $m)<li>{{ $m }}</li>@endforeach</ul>
                        @endif
                    @endforeach
                </div>
            @endif

            @unless ($empresa->produccion)
                <div class="border-t border-byt-line pt-4">
                    <p class="text-sm text-byt-grey mb-2">Pasar a producción requiere: configuración completa, certificado y usuario SOL reales, y un comprobante aceptado en beta.</p>
                    @if ($empresa->cuenta?->enPrueba())
                        <p class="text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3 mb-3">Estás en la prueba gratuita, que solo emite en beta. <a href="{{ route('app.plan') }}" class="underline font-semibold">Elige un plan</a> para pasar a producción.</p>
                    @endif
                    <button type="button" wire:click="pasarAProduccion" @disabled(! $empresa->puedePasarAProduccion())
                            wire:confirm="Desde ahora los comprobantes se enviarán a SUNAT con validez tributaria. ¿Continuar?" class="btn-byt">Pasar a producción</button>
                </div>
            @endunless
        @endif

        </fieldset>
    </div>
</div>
