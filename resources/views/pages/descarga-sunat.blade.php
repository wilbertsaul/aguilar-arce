@extends('layouts.app')

@section('title', 'Descarga de comprobantes SUNAT · BYT SOLUTION')
@section('meta_description', 'Descarga real del XML y CDR de tus comprobantes SUNAT, lista los comprobantes de compras de un mes vía SIRE y descarga una muestra.')

@section('content')
@php
    $whatsapp = $whatsapp ?? \App\Models\Setting::get('contacto_whatsapp', '51957129087');
    $waTodos = "https://wa.me/{$whatsapp}?text=" . rawurlencode('Hola, quiero acceder a la descarga de todos los comprobantes de mi empresa.');
    $waCuenta = "https://wa.me/{$whatsapp}?text=" . rawurlencode('Hola, quiero una cuenta en BYT SOLUTION para descargar mis comprobantes SUNAT.');
@endphp

{{-- Hero --}}
<section class="relative overflow-hidden byt-gradient">
    <div class="absolute inset-0 pattern-dots opacity-30"></div>
    <div class="relative z-10 max-w-container-max mx-auto px-gutter py-12 md:py-16">
        <a href="{{ route('home') }}" class="inline-flex items-center gap-2 text-white/60 hover:text-white transition-colors text-sm mb-6 font-byt">
            <span class="material-symbols-outlined text-[18px]">arrow_back</span>
            Volver al inicio
        </a>

        <div class="max-w-2xl byt-surface">
            <div class="flex flex-wrap items-center gap-2 mb-4">
                <span class="byt-badge-demo !bg-white/10 !text-white !border-white/25">XML · CDR reales</span>
                <span class="byt-badge-demo !bg-white/10 !text-white !border-white/25">Listado por mes vía SIRE</span>
            </div>

            <h1 class="font-byt font-extrabold text-3xl sm:text-4xl lg:text-5xl text-white leading-[1.1] tracking-tight">
                Descarga de comprobantes SUNAT
            </h1>
            <p class="text-base sm:text-lg text-white/75 mt-4 leading-relaxed font-byt">
                Descarga el XML y el CDR de un comprobante con tus credenciales SOL, o lista los comprobantes de compras de un mes
                directamente desde el SIRE de SUNAT y descarga uno de muestra.
            </p>

            <div class="flex flex-wrap items-center gap-x-5 gap-y-2.5 pt-5 text-white/65 text-xs font-byt">
                <span class="flex items-center gap-1.5"><span class="material-symbols-outlined text-[16px]">verified</span> Documentos reales de SUNAT</span>
                <span class="flex items-center gap-1.5"><span class="material-symbols-outlined text-[16px]">lock</span> Credenciales no se almacenan</span>
                <span class="flex items-center gap-1.5"><span class="material-symbols-outlined text-[16px]">download</span> ZIP con XML + CDR + PDF</span>
            </div>
        </div>
    </div>
</section>

{{-- Aplicación --}}
<section class="py-10 md:py-14 bg-byt-mist min-h-[60vh]">
    <div class="max-w-4xl mx-auto px-gutter">

        {{-- Pestañas --}}
        <div class="flex flex-wrap gap-2 mb-6">
            <button type="button" id="tab-individual" class="toggle-pill active">Consulta individual (real)</button>
            <button type="button" id="tab-listado" class="toggle-pill">Listado por mes (real)</button>
        </div>

        @if (! $descargaConfig['jsonpeConfigurado'])
            <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700 mb-6">
                El servicio de descarga no está configurado en este entorno.
            </div>
        @endif

        {{-- ===================== Panel individual ===================== --}}
        <div id="panel-individual" class="byt-surface bg-white rounded-2xl border border-byt-line shadow-xl overflow-hidden p-6 sm:p-9">
            <h2 class="font-byt font-extrabold text-xl text-byt-navy">Descarga de un comprobante</h2>
            <p class="text-sm text-byt-grey mt-1 mb-6">
                Ingresa tus credenciales SOL (usuario principal) y los datos del comprobante. Se descargará un ZIP con el XML,
                el CDR (si SUNAT lo incluye) y un PDF referencial generado a partir del XML.
            </p>

            <form id="form-individual" class="space-y-5">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="byt-label" for="ds-ruc">RUC de tu empresa (receptor)</label>
                        <input id="ds-ruc" name="ruc" class="byt-input font-mono" maxlength="11" inputmode="numeric" placeholder="20XXXXXXXXX" required>
                    </div>
                    <div>
                        <label class="byt-label" for="ds-sol-user">Usuario SOL principal</label>
                        <input id="ds-sol-user" name="sol_user" class="byt-input" maxlength="50" placeholder="USUARIO" autocomplete="off" required>
                    </div>
                    <div>
                        <label class="byt-label" for="ds-sol-pass">Clave SOL</label>
                        <input id="ds-sol-pass" name="sol_password" type="password" class="byt-input" maxlength="100" autocomplete="off" required>
                    </div>
                    <div>
                        <label class="byt-label" for="ds-ruc-emisor">RUC del emisor</label>
                        <input id="ds-ruc-emisor" name="ruc_emisor" class="byt-input font-mono" maxlength="11" inputmode="numeric" placeholder="20XXXXXXXXX" required>
                    </div>
                    <div>
                        <label class="byt-label" for="ds-tipo">Tipo de comprobante</label>
                        <select id="ds-tipo" name="tipo_comprobante" class="byt-input" required>
                            @foreach ($descargaConfig['tipos'] as $cod => $nombre)
                                <option value="{{ $cod }}">{{ $cod }} — {{ $nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="byt-label" for="ds-serie">Serie</label>
                            <input id="ds-serie" name="serie" class="byt-input font-mono text-center" maxlength="4" placeholder="F001" required>
                        </div>
                        <div>
                            <label class="byt-label" for="ds-corr">Correlativo</label>
                            <input id="ds-corr" name="correlativo" class="byt-input font-mono text-center" maxlength="8" placeholder="1" required>
                        </div>
                    </div>
                </div>

                <label class="flex items-start gap-2.5 text-xs text-byt-grey cursor-pointer">
                    <input type="checkbox" name="consentimiento" value="1" class="mt-0.5" required>
                    <span>Autorizo el uso de mis credenciales SOL únicamente para esta consulta. <strong class="text-byt-navy">No se almacenan ni se registran.</strong></span>
                </label>

                <div class="flex flex-col sm:flex-row sm:items-center gap-3 pt-2">
                    <button type="submit" id="btn-descargar" class="btn-byt">
                        <span class="material-symbols-outlined text-[18px]">download</span>
                        Descargar comprobante (ZIP)
                    </button>
                    <span id="ds-estado" class="text-xs text-byt-grey" role="status"></span>
                </div>

                <p class="text-[11px] text-byt-grey">
                    Cupo: {{ $descargaConfig['limitePorIp'] }} consulta por día por IP · {{ $descargaConfig['globalDia'] }} consultas por día en total en esta página.
                </p>
            </form>

            <div id="ds-resultado" class="hidden mt-6 bg-byt-blue-soft border border-byt-blue/30 rounded-xl p-5">
                <p class="font-byt font-extrabold text-byt-navy text-sm mb-2">Descarga iniciada</p>
                <p id="ds-resumen" class="text-xs text-byt-grey"></p>
            </div>
        </div>

        {{-- ===================== Panel listado por mes ===================== --}}
        <div id="panel-listado" class="hidden space-y-5"
             data-por-pagina="{{ $descargaConfig['porPagina'] }}"
             data-wa-todos="{{ $waTodos }}">

            {{-- Paso 1: guía --}}
            {{-- Por revisar: rutas de menú tomadas de los manuales de servicios web de SUNAT (cpe.sunat.gob.pe). Confirmar contra la versión vigente del Manual de Servicios Web API SIRE Compras. --}}
            <div class="byt-surface bg-white rounded-2xl border border-byt-line shadow-xl p-6 sm:p-9">
                <p class="text-[11px] font-bold uppercase tracking-wider text-byt-blue mb-1">Paso 1</p>
                <h2 class="font-byt font-extrabold text-xl text-byt-navy">Configura tus credenciales de API SUNAT</h2>
                <p class="text-sm text-byt-grey mt-1 mb-5">
                    Para listar tus comprobantes del mes usamos el SIRE de SUNAT. Además de tu usuario y clave SOL,
                    SUNAT exige credenciales de una aplicación registrada: el <strong>Client ID</strong> y el <strong>Client Secret</strong>.
                </p>

                <div class="grid gap-4 md:grid-cols-2 text-sm text-byt-grey">
                    <div class="bg-byt-mist rounded-xl p-4">
                        <p class="font-bold text-byt-navy mb-1">¿Qué son el Client ID y el Client Secret?</p>
                        <p>Son el identificador y la clave de una "aplicación" que registras en SUNAT para usar sus servicios API (SIRE, GRE).
                            Junto con tu RUC, usuario y clave SOL, permiten a SUNAT emitir un permiso temporal (token) para consultar tus registros.</p>
                    </div>
                    <div class="bg-byt-mist rounded-xl p-4">
                        <p class="font-bold text-byt-navy mb-1">Datos que necesitarás</p>
                        <ul class="list-disc pl-5 space-y-0.5">
                            <li>RUC de la empresa</li>
                            <li>Usuario SOL y clave SOL</li>
                            <li>Client ID y Client Secret</li>
                            <li>El período (mes) a consultar</li>
                        </ul>
                    </div>
                </div>

                <ol class="mt-5 space-y-2.5 text-sm text-byt-grey list-decimal pl-5">
                    <li>Ingresa a <strong>SUNAT Operaciones en Línea (SOL)</strong> con tu RUC, usuario y clave SOL (de preferencia el usuario principal).</li>
                    <li>En el menú <strong>Empresas</strong>, entra a <strong>Credenciales de API SUNAT → Gestión de Credenciales de API SUNAT</strong>.</li>
                    <li>Registra una aplicación nueva: SUNAT pide un nombre para identificarla y una URL (puede ser la web de tu empresa).</li>
                    <li>SUNAT genera el <strong>ID (Client ID)</strong> y la <strong>clave (Client Secret)</strong>. Guárdalos en un lugar seguro: este registro se hace una sola vez.</li>
                    <li>Verifica que el usuario SOL que usarás tenga acceso al <strong>SIRE</strong> (Registro de Compras). Si usas un usuario secundario, el usuario principal debe darle ese perfil.</li>
                </ol>

                <div class="mt-5 bg-amber-50 border border-amber-200 rounded-xl p-4 text-xs text-amber-800 flex gap-2.5">
                    <span class="material-symbols-outlined text-[18px]">shield_lock</span>
                    <p>
                        <strong>Tus credenciales se usan solo para esta consulta y no se guardan en nuestra base de datos.</strong>
                        Se mantienen cifradas en el servidor como máximo {{ (int) config('consultas.sunat_preview_ttl_minutos', 120) }} minutos
                        para permitir la descarga de muestra y se borran al usarla. Nunca compartas tu clave SOL ni tu Client Secret por correo o chat.
                    </p>
                </div>

                <label class="mt-5 flex items-center gap-2.5 text-sm text-byt-navy font-semibold cursor-pointer">
                    <input type="checkbox" id="lst-guia-ok" class="mt-0.5">
                    Ya tengo mi Client ID y Client Secret
                </label>
            </div>

            {{-- Paso 2: formulario --}}
            <div id="lst-paso2" class="byt-surface bg-white rounded-2xl border border-byt-line shadow-xl p-6 sm:p-9 opacity-50 pointer-events-none" aria-disabled="true">
                <p class="text-[11px] font-bold uppercase tracking-wider text-byt-blue mb-1">Paso 2</p>
                <h2 class="font-byt font-extrabold text-xl text-byt-navy">Lista los comprobantes del mes</h2>
                <p class="text-sm text-byt-grey mt-1 mb-6">
                    Consultamos la propuesta del <strong>Registro de Compras (RCE)</strong> en SIRE: verás los comprobantes que
                    <strong>recibió</strong> tu empresa en ese mes (no tus ventas).
                </p>

                <form id="form-listado" class="space-y-5">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <label class="byt-label" for="lst-ruc">RUC de la empresa</label>
                            <input id="lst-ruc" name="ruc" class="byt-input font-mono" maxlength="11" inputmode="numeric" placeholder="20XXXXXXXXX" required>
                        </div>
                        <div>
                            <label class="byt-label" for="lst-periodo">Período (mes)</label>
                            <input id="lst-periodo" name="periodo" type="month" class="byt-input" max="{{ now()->format('Y-m') }}" value="{{ now()->subMonth()->format('Y-m') }}" required>
                        </div>
                        <div>
                            <label class="byt-label" for="lst-sol-user">Usuario SOL</label>
                            <input id="lst-sol-user" name="sol_user" class="byt-input" maxlength="50" autocomplete="off" required>
                        </div>
                        <div>
                            <label class="byt-label" for="lst-sol-pass">Clave SOL</label>
                            <input id="lst-sol-pass" name="sol_password" type="password" class="byt-input" maxlength="100" autocomplete="off" required>
                        </div>
                        <div>
                            <label class="byt-label" for="lst-client-id">Client ID</label>
                            <input id="lst-client-id" name="client_id" class="byt-input font-mono" maxlength="200" autocomplete="off" required>
                        </div>
                        <div>
                            <label class="byt-label" for="lst-client-secret">Client Secret</label>
                            <input id="lst-client-secret" name="client_secret" type="password" class="byt-input font-mono" maxlength="200" autocomplete="off" required>
                        </div>
                    </div>

                    <label class="flex items-start gap-2.5 text-xs text-byt-grey cursor-pointer">
                        <input type="checkbox" name="consentimiento" value="1" class="mt-0.5" required>
                        <span>Autorizo el uso de mis credenciales únicamente para listar este período y descargar un comprobante de muestra.</span>
                    </label>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-3 pt-1">
                        <button type="submit" id="btn-listar" class="btn-byt">
                            <span class="material-symbols-outlined text-[18px]">list_alt</span>
                            Listar comprobantes
                        </button>
                        <span id="lst-estado" class="text-xs text-byt-grey" role="status"></span>
                    </div>

                    <p class="text-[11px] text-byt-grey">
                        Cupo: {{ $descargaConfig['limitePorIpRuc'] }} listado por día por RUC desde tu conexión · {{ $descargaConfig['globalDia'] }} consultas por día en total en esta página.
                        Si SUNAT rechaza las credenciales o el mes no tiene comprobantes, no se descuenta cupo.
                    </p>
                </form>

                <div id="lst-error" class="hidden mt-5 bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700"></div>
            </div>

            {{-- Paso 3: listado --}}
            <div id="lst-paso3" class="hidden byt-surface bg-white rounded-2xl border border-byt-line shadow-xl p-6 sm:p-9">
                <p class="text-[11px] font-bold uppercase tracking-wider text-byt-blue mb-1">Paso 3</p>
                <div class="flex flex-wrap items-end justify-between gap-2">
                    <h2 class="font-byt font-extrabold text-xl text-byt-navy">Comprobantes del período <span id="lst-titulo-periodo"></span></h2>
                    <span id="lst-total" class="text-xs text-byt-grey"></span>
                </div>
                <p class="text-sm text-byt-grey mt-1 mb-5">
                    Puedes descargar <strong>1</strong> de los {{ $descargaConfig['validos'] }} comprobantes habilitados como muestra (XML + CDR + PDF referencial).
                    Para descargar todos, <a href="{{ $waTodos }}" target="_blank" rel="noopener noreferrer" class="text-byt-blue font-semibold underline">contáctanos</a>.
                </p>

                <div id="lst-muestra-aviso" class="hidden mb-4 rounded-xl p-4 text-sm" role="alert"></div>

                <div class="overflow-x-auto -mx-2">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="text-left text-byt-grey border-b border-byt-line">
                                <th class="py-2 px-2">Fecha</th>
                                <th class="py-2 px-2">Emisor</th>
                                <th class="py-2 px-2">Comprobante</th>
                                <th class="py-2 px-2 text-right">Total</th>
                                <th class="py-2 px-2 text-right">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="lst-tabla"></tbody>
                    </table>
                </div>

                <div class="flex items-center justify-between mt-4">
                    <button type="button" id="lst-prev" class="btn-byt-outline !py-1.5 !px-3 text-xs">
                        <span class="material-symbols-outlined text-[16px]">chevron_left</span> Anterior
                    </button>
                    <span id="lst-pagina" class="text-xs text-byt-grey"></span>
                    <button type="button" id="lst-next" class="btn-byt-outline !py-1.5 !px-3 text-xs">
                        Siguiente <span class="material-symbols-outlined text-[16px]">chevron_right</span>
                    </button>
                </div>

                <p id="lst-muestra-estado" class="text-xs text-byt-grey mt-4" role="status"></p>
            </div>

            {{-- Paso 4: CTA --}}
            <div id="lst-paso4" class="hidden byt-surface rounded-2xl border border-byt-blue/30 bg-byt-blue-soft p-6 sm:p-9">
                <p class="text-[11px] font-bold uppercase tracking-wider text-byt-blue mb-1">Paso 4</p>
                <h2 class="font-byt font-extrabold text-xl text-byt-navy">Descarga todos tus comprobantes desde el portal</h2>
                <p class="text-sm text-byt-grey mt-1 mb-5">
                    En el portal de clientes descargas los comprobantes del mes completo en un solo ZIP, según el plan que elijas.
                </p>
                <div class="flex flex-col sm:flex-row gap-3">
                    <a href="{{ route('cliente.login') }}" class="btn-byt">
                        <span class="material-symbols-outlined text-[18px]">login</span>
                        Iniciar sesión
                    </a>
                    <a href="{{ $waCuenta }}" target="_blank" rel="noopener noreferrer" class="btn-byt-outline">
                        <span class="material-symbols-outlined text-[18px]">chat</span>
                        ¿No tienes cuenta? Contáctanos
                    </a>
                </div>
            </div>
        </div>

        {{-- Aviso --}}
        <div class="mt-6 bg-byt-blue-soft border border-byt-blue/25 rounded-xl p-4 flex items-start gap-3">
            <span class="material-symbols-outlined text-[20px] text-byt-blue mt-0.5">info</span>
            <p class="text-xs text-byt-grey leading-relaxed">
                <strong class="text-byt-navy">Sobre los documentos.</strong> El XML y el CDR provienen de SUNAT. El PDF incluido es una
                <strong>representación referencial generada a partir del XML</strong>, no la representación impresa oficial: el documento con validez legal es el XML firmado.
                El CDR puede no estar disponible para algunos comprobantes (por ejemplo, boletas informadas por resumen diario).
            </p>
        </div>
    </div>
</section>

@push('scripts')
    @vite('resources/js/descarga-sunat.js')
@endpush
@endsection
