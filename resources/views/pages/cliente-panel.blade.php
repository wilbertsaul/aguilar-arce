@extends('layouts.app')

@section('title', 'Panel del cliente · BYT SOLUTION')

@section('content')
@php
    $sub = $suscripcion;
    $cred = $sireCreds->first();
    $waLote = "https://wa.me/{$whatsapp}?text=" . rawurlencode('Hola, quiero cotizar la descarga masiva por período para mi empresa.');
@endphp

<section class="py-10 bg-byt-mist min-h-[70vh]">
    <div class="max-w-5xl mx-auto px-gutter space-y-6">

        {{-- Saldo --}}
        <div class="bg-white rounded-2xl border border-byt-line shadow-sm p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <p class="text-xs text-byt-grey font-byt font-bold uppercase tracking-wider">Bienvenido, {{ $user->name }}</p>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy mt-1">Tu panel de descargas</h1>
                @if ($user->sinLimites())
                    <p class="text-sm text-byt-grey mt-1">
                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-bold px-2 py-0.5">Usuario de prueba · sin límites</span>
                    </p>
                @elseif ($sub)
                    <p class="text-sm text-byt-grey mt-1">
                        Plan: <strong class="text-byt-navy">{{ $sub->plan->nombre ?? '—' }}</strong>
                        ({{ $sub->plan->periodicidad ?? '' }}) ·
                        Vence el {{ optional($sub->expira_at)->format('d/m/Y') }}
                    </p>
                @endif
            </div>
            <div class="text-right">
                <p class="text-[11px] text-byt-grey font-byt font-bold uppercase tracking-wider">Consultas disponibles</p>
                @if ($user->sinLimites())
                    <p class="font-byt font-extrabold text-3xl text-emerald-600">∞</p>
                    <p class="text-xs text-byt-grey">sin límite</p>
                @else
                    <p class="font-mono font-bold text-3xl text-byt-blue">{{ $sub ? $sub->saldo() : 0 }}</p>
                    @if ($sub)
                        <p class="text-xs text-byt-grey">{{ $sub->consultas_usadas }} / {{ $sub->consultas_incluidas }} usadas</p>
                    @endif
                @endif
            </div>
        </div>

        @if (session('error'))
            <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">{{ session('error') }}</div>
        @endif
        @if (session('status'))
            <div class="bg-green-50 border border-green-200 rounded-xl p-4 text-sm text-green-700">{{ session('status') }}</div>
        @endif

        {{-- Descarga individual --}}
        <div class="bg-white rounded-2xl border border-byt-line shadow-sm p-6">
            <h2 class="font-byt font-extrabold text-lg text-byt-navy mb-1">Descarga individual (real)</h2>
            <p class="text-sm text-byt-grey mb-5">Descarga XML + CDR + PDF de un comprobante. Cada descarga consume 1 consulta.</p>

            @if ($cred)
                <p class="text-sm text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-xl p-3 mb-4">
                    Tus datos están precargados. Solo cambia el <strong>RUC del emisor</strong>, el <strong>tipo</strong> y la <strong>serie/correlativo</strong> del comprobante que quieras descargar.
                </p>
            @endif

            <form id="form-descarga" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="byt-label" for="p-ruc">RUC de tu empresa (receptor)</label>
                        <input id="p-ruc" name="ruc" class="byt-input font-mono" maxlength="11" value="{{ $cred?->ruc }}" required>
                    </div>
                    <div>
                        <label class="byt-label" for="p-sol-user">Usuario SOL principal</label>
                        <input id="p-sol-user" name="sol_user" class="byt-input" maxlength="50" value="{{ $cred?->sol_principal_usuario ?: $cred?->sol_usuario }}" required>
                    </div>
                    <div>
                        <label class="byt-label" for="p-sol-pass">Clave SOL</label>
                        <input id="p-sol-pass" name="sol_password" type="password" class="byt-input" maxlength="100" value="{{ $cred?->sol_principal_clave ?: $cred?->sol_clave }}" required>
                    </div>
                    <div>
                        <label class="byt-label" for="p-ruc-emisor">RUC del emisor</label>
                        <input id="p-ruc-emisor" name="ruc_emisor" class="byt-input font-mono" maxlength="11" required>
                    </div>
                    <div>
                        <label class="byt-label" for="p-tipo">Tipo de comprobante</label>
                        <select id="p-tipo" name="tipo_comprobante" class="byt-input" required>
                            @foreach ($tipos as $cod => $nombre)
                                <option value="{{ $cod }}">{{ $cod }} — {{ $nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="byt-label" for="p-serie">Serie</label>
                            <input id="p-serie" name="serie" class="byt-input font-mono text-center" maxlength="4" required>
                        </div>
                        <div>
                            <label class="byt-label" for="p-corr">Correlativo</label>
                            <input id="p-corr" name="correlativo" class="byt-input font-mono text-center" maxlength="8" required>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center gap-3 pt-2">
                    <button type="submit" id="btn-descargar" class="btn-byt">
                        <span class="material-symbols-outlined text-[18px]">download</span>
                        Descargar comprobante (ZIP)
                    </button>
                    <span id="p-estado" class="text-xs text-byt-grey"></span>
                </div>
            </form>
        </div>

        {{-- Credenciales SIRE --}}
        <div class="bg-white rounded-2xl border border-byt-line shadow-sm p-6">
            <h2 class="font-byt font-extrabold text-lg text-byt-navy mb-1">Configuración SIRE (credenciales)</h2>
            <p class="text-sm text-byt-grey mb-4">Para descargar por lote necesitas un <strong>usuario secundario SOL</strong> y credenciales de API SUNAT. No se requiere certificado digital.</p>

            <details class="mb-4 text-sm text-byt-grey">
                <summary class="cursor-pointer font-byt font-bold text-byt-navy">¿Cómo crear el usuario secundario y las credenciales? (paso a paso)</summary>
                <ol class="list-decimal ml-5 mt-2 space-y-1">
                    <li>Ingresa a <a href="https://www.sunat.gob.pe/sol.html" target="_blank" rel="noopener" class="text-byt-blue underline">SUNAT Operaciones en Línea</a> con tu RUC + usuario principal + Clave SOL.</li>
                    <li><strong>Crear usuario secundario:</strong> Menú <em>Empresas → Usuarios secundarios</em> → ingresa el DNI del usuario secundario, asígnale clave SOL propia y activa los perfiles <em>SIRE (RCE/RVIE)</em>.</li>
                    <li><strong>Credenciales de API:</strong> Menú <em>Empresas → Credenciales de API SUNAT → Gestión Credenciales de API SUNAT</em>.</li>
                    <li>Registra tu aplicación (nombre + URL cualquiera), selecciona el servicio <strong>"MIGE RCE y RVIE – SIRE"</strong> y alcance <strong>Desktop</strong>.</li>
                    <li>Guarda y acepta. SUNAT te entrega <code>client_id</code> y <code>client_secret</code>. Cópialos (si regeneras, las anteriores se invalidan).</li>
                    <li>Pega aquí abajo el RUC, el usuario SOL <em>secundario</em> (y su clave), y el client_id/client_secret. Guarda.</li>
                    <li><strong>Usuario principal:</strong> para descargar XML/PDF, SUNAT exige el <em>usuario principal</em> (el secundario solo lista). Ingresa también su usuario y clave SOL. Si los dejas vacíos, se usará el secundario (puede fallar).</li>
                </ol>
            </details>

            @if ($cred)
                <p class="text-sm text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-xl p-3 mb-4">
                    Ya tienes credenciales guardadas para el RUC <strong>{{ $cred->ruc }}</strong>. Los datos están precargados; edita solo lo que necesites y pulsa <strong>Guardar</strong>.
                </p>
            @endif

            <form id="form-cred" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @csrf
                <div>
                    <label class="byt-label" for="c-ruc">RUC de tu empresa</label>
                    <input id="c-ruc" name="ruc" class="byt-input font-mono" maxlength="11" value="{{ $cred?->ruc }}" required>
                </div>
                <div>
                    <label class="byt-label" for="c-sol-user">Usuario SOL secundario</label>
                    <input id="c-sol-user" name="sol_usuario" class="byt-input" maxlength="50" value="{{ $cred?->sol_usuario }}" required>
                </div>
                <div>
                    <label class="byt-label" for="c-sol-pass">Clave SOL del secundario</label>
                    <input id="c-sol-pass" name="sol_clave" type="password" class="byt-input" maxlength="100" value="{{ $cred?->sol_clave }}" required>
                </div>
                <div>
                    <label class="byt-label" for="c-princ-user">Usuario SOL principal <span class="text-byt-grey font-normal">(para XML/PDF)</span></label>
                    <input id="c-princ-user" name="sol_principal_usuario" class="byt-input" maxlength="50" value="{{ $cred?->sol_principal_usuario }}" placeholder="Opcional: si no lo indicas se usa el secundario">
                </div>
                <div>
                    <label class="byt-label" for="c-princ-pass">Clave SOL del principal</label>
                    <input id="c-princ-pass" name="sol_principal_clave" type="password" class="byt-input" maxlength="100" value="{{ $cred?->sol_principal_clave }}" placeholder="Opcional">
                </div>
                <div>
                    <label class="byt-label" for="c-client-id">client_id (SUNAT)</label>
                    <input id="c-client-id" name="client_id" class="byt-input font-mono" maxlength="200" value="{{ $cred?->client_id }}" required>
                </div>
                <div class="md:col-span-2">
                    <label class="byt-label" for="c-client-secret">client_secret (SUNAT)</label>
                    <input id="c-client-secret" name="client_secret" type="password" class="byt-input font-mono" maxlength="200" value="{{ $cred?->client_secret }}" required>
                </div>
                <div class="md:col-span-2 flex items-center gap-3">
                    <button type="submit" id="btn-cred" class="btn-byt">Guardar credenciales</button>
                    <span id="c-estado" class="text-xs text-byt-grey"></span>
                </div>
            </form>
        </div>

        {{-- Lote --}}
        <div class="bg-white rounded-2xl border border-byt-line shadow-sm p-6">
            <h2 class="font-byt font-extrabold text-lg text-byt-navy mb-1">Descarga por lote (por período)</h2>
            <p class="text-sm text-byt-grey mb-4">Descarga masiva de todos los comprobantes de un período (RCE). Cada comprobante del período consume 1 consulta. Si no hay saldo suficiente para todos, se descargan los que alcancen y el ZIP incluye esos.</p>

            @if ($sireCreds->isEmpty())
                <p class="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-xl p-3">
                    Configura primero tus credenciales SIRE en la sección de arriba para poder descargar por lote.
                </p>
            @else
                <form id="form-lote" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
                    @csrf
                    @if ($sireCreds->count() > 1)
                        <div class="md:col-span-1">
                            <label class="byt-label" for="l-cred">Empresa (RUC)</label>
                            <select id="l-cred" name="credencial_id" class="byt-input" required>
                                @foreach ($sireCreds as $c)
                                    <option value="{{ $c->id }}">{{ $c->ruc }}{{ $c->user->name ? '' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <input type="hidden" name="credencial_id" value="{{ $sireCreds->first()->id }}">
                        <div class="md:col-span-1">
                            <label class="byt-label">RUC de tu empresa</label>
                            <div class="byt-input font-mono bg-byt-mist/40 text-byt-grey cursor-default" readonly>{{ $sireCreds->first()->ruc }}</div>
                        </div>
                    @endif
                    <div>
                        <label class="byt-label" for="l-periodo">Mes a descargar</label>
                        <input id="l-periodo" name="periodo" type="month" class="byt-input font-mono" required>
                    </div>
                    <div>
                        <button type="submit" id="btn-lote" class="btn-byt">Iniciar descarga masiva</button>
                    </div>
                </form>
                <p class="text-xs text-byt-grey mt-3">Se descargan <strong>todos</strong> los comprobantes del mes (facturas, boletas, notas de crédito/débito y demás). Cada comprobante consume 1 consulta.</p>
            @endif

            <div id="lote-progreso" class="mt-5 hidden">
                <div class="flex items-center justify-between text-xs text-byt-grey mb-1">
                    <span id="lote-estado-txt">Procesando…</span>
                    <span id="lote-pct">0%</span>
                </div>
                <div class="w-full h-2 rounded-full bg-byt-line overflow-hidden">
                    <div id="lote-barra" class="h-full bg-byt-blue transition-all" style="width:0%"></div>
                </div>
                <p class="text-xs text-byt-grey mt-2">
                    <span id="lote-ok">0</span> OK · <span id="lote-err">0</span> errores ·
                    <span id="lote-total">0</span> total ·
                    créditos cliente: <span id="lote-cc">0</span> · json.pe: <span id="lote-cj">0</span>
                </p>
                <div id="lote-zip" class="mt-3 hidden">
                    <a id="lote-zip-link" href="#" class="btn-byt">
                        <span class="material-symbols-outlined text-[17px]">download</span>
                        Descargar ZIP del período
                    </a>
                </div>
                <p id="lote-error" class="text-xs text-red-600 mt-2 hidden"></p>
            </div>
        </div>

        {{-- Historial --}}
        <div class="bg-white rounded-2xl border border-byt-line shadow-sm p-6">
            <h2 class="font-byt font-extrabold text-lg text-byt-navy mb-4">Historial de descargas</h2>
            @if ($consumos->isEmpty())
                <p class="text-sm text-byt-grey">Aún no has descargado comprobantes.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-[11px] font-byt font-extrabold uppercase tracking-wider text-byt-grey border-b-2 border-byt-line">
                                <th class="py-2 pr-2">Fecha</th>
                                <th class="py-2 pr-2">Emisor</th>
                                <th class="py-2 pr-2">Tipo</th>
                                <th class="py-2 pr-2">Serie-Nro</th>
                                <th class="py-2 pr-2">Docs</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($consumos as $c)
                                <tr class="border-b border-byt-line/60">
                                    <td class="py-2 pr-2 text-xs">{{ $c->created_at->format('d/m/Y H:i') }}</td>
                                    <td class="py-2 pr-2 font-mono text-xs">{{ $c->ruc_emisor }}</td>
                                    <td class="py-2 pr-2 text-xs">{{ $c->tipo_comprobante }}</td>
                                    <td class="py-2 pr-2 font-mono text-xs">{{ $c->serie }}-{{ $c->correlativo }}</td>
                                    <td class="py-2 pr-2 text-xs">
                                        @if (is_array($c->documentos))
                                            {{ implode(', ', array_keys(array_filter($c->documentos))) }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Suscripción y pago (Culqi) --}}
        <div class="bg-white rounded-2xl border border-byt-line shadow-sm p-6">
            <h2 class="font-byt font-extrabold text-lg text-byt-navy mb-1">Mi suscripción</h2>
            @if ($user->sinLimites())
                <p class="text-sm text-byt-grey">Estás en modo <strong>usuario de prueba · sin límites</strong>. No requiere paquete.</p>
            @elseif ($sub)
                <p class="text-sm text-byt-grey mt-1">
                    Plan: <strong class="text-byt-navy">{{ $sub->plan->nombre ?? '—' }}</strong>
                    · {{ $sub->consultas_incluidas }} consultas incluidas ·
                    saldo: <strong class="font-mono text-byt-blue">{{ $sub->saldo() }}</strong>
                    · vence el {{ optional($sub->expira_at)->format('d/m/Y') }}
                </p>
            @else
                <p class="text-sm text-byt-grey mt-1">No tienes una suscripción activa.</p>
            @endif

            @if (! $user->sinLimites())
                <div class="mt-4 flex flex-col sm:flex-row sm:items-end gap-3">
                    <div>
                        <label class="byt-label" for="p-plan">Plan</label>
                        <select id="p-plan" name="plan_id" class="byt-input">
                            @foreach ($planes as $pl)
                                <option value="{{ $pl->id }}" {{ ($sub?->plan_id ?? '') == $pl->id ? 'selected' : '' }}>
                                    {{ $pl->nombre }} · {{ $pl->periodicidad }} · S/ {{ number_format((float) $pl->precio, 2) }} · {{ $pl->consultas }} consultas
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <button type="button" id="btn-pago" class="btn-byt">
                        <span class="material-symbols-outlined text-[17px]">credit_card</span>
                        Pagar con Culqi (Yape / tarjeta)
                    </button>
                    <span id="p-pago-estado" class="text-xs text-byt-grey"></span>
                </div>
                <p class="text-xs text-byt-grey mt-2">Pago con Yape o tarjeta · activación inmediata al aprobarse el pago.</p>
            @endif
        </div>

        {{-- Logout --}}
        <div class="text-right">
            <form method="POST" action="{{ route('cliente.logout') }}" class="inline">
                @csrf
                <button type="submit" class="text-xs text-byt-grey hover:text-byt-navy">Cerrar sesión</button>
            </form>
        </div>
    </div>
</section>

@push('scripts')
<script>
(() => {
    const form = document.getElementById('form-descarga');
    const btn = document.getElementById('btn-descargar');
    const estado = document.getElementById('p-estado');

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        estado.textContent = 'Descargando…';
        btn.disabled = true;

        const fd = new FormData(form);
        try {
            const resp = await fetch('{{ route('cliente.descargar') }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/zip, application/json',
                },
                body: fd,
            });

            if (!resp.ok) {
                let msg = 'No se pudo completar la descarga.';
                try { const j = await resp.json(); if (j && j.mensaje) msg = j.mensaje; } catch (_) {}
                estado.textContent = msg;
                return;
            }

            const blob = await resp.blob();
            const cd = resp.headers.get('Content-Disposition') || '';
            const m = cd.match(/filename="?([^"]+)"?/);
            const filename = m ? m[1] : 'comprobante.zip';

            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url; a.download = filename;
            document.body.appendChild(a); a.click(); a.remove();
            URL.revokeObjectURL(url);

            estado.textContent = 'Descarga completada: ' + filename;
            setTimeout(() => window.location.reload(), 1500);
        } catch (err) {
            estado.textContent = 'Error de red. Intente nuevamente.';
        } finally {
            btn.disabled = false;
        }
    });
})();

(() => {
    // Guardar credenciales SIRE
    const formCred = document.getElementById('form-cred');
    const btnCred = document.getElementById('btn-cred');
    const estadoCred = document.getElementById('c-estado');
    if (formCred) {
        formCred.addEventListener('submit', async (e) => {
            e.preventDefault();
            estadoCred.textContent = 'Guardando…';
            btnCred.disabled = true;
            const fd = new FormData(formCred);
            try {
                const resp = await fetch('{{ route('cliente.lote.credenciales') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '', 'Accept': 'application/json' },
                    body: fd,
                });
                const j = await resp.json();
                if (!resp.ok || !j.ok) {
                    estadoCred.textContent = j.mensaje || (j.errores ? Object.values(j.errores).flat().join(' ') : 'Error');
                    return;
                }
                estadoCred.textContent = j.mensaje || 'Guardado.';
            } catch (err) {
                estadoCred.textContent = 'Error de red.';
            } finally {
                btnCred.disabled = false;
            }
        });
    }

    // Iniciar lote
    const formLote = document.getElementById('form-lote');
    const btnLote = document.getElementById('btn-lote');
    const prog = document.getElementById('lote-progreso');
    const txtEstado = document.getElementById('lote-estado-txt');
    const pct = document.getElementById('lote-pct');
    const barra = document.getElementById('lote-barra');
    const elOk = document.getElementById('lote-ok');
    const elErr = document.getElementById('lote-err');
    const elTotal = document.getElementById('lote-total');
    const elCc = document.getElementById('lote-cc');
    const elCj = document.getElementById('lote-cj');
    const elZip = document.getElementById('lote-zip');
    const elZipLink = document.getElementById('lote-zip-link');
    const elError = document.getElementById('lote-error');

    let pollTimer = null;

    async function poll(loteId) {
        try {
            const resp = await fetch(`/panel/lote/${loteId}/estado`);
            const j = await resp.json();
            const pctVal = j.porcentaje || 0;
            pct.textContent = pctVal + '%';
            barra.style.width = pctVal + '%';
            elOk.textContent = j.items_ok;
            elErr.textContent = j.items_error;
            elTotal.textContent = j.total_items;
            elCc.textContent = j.creditos_cliente;
            elCj.textContent = j.creditos_jsonpe;
            txtEstado.textContent = j.estado;

            if (j.error) {
                elError.textContent = j.error;
                elError.classList.remove('hidden');
            }

            if (j.zip_disponible) {
                elZip.classList.remove('hidden');
                elZipLink.href = `/panel/lote/${loteId}/zip`;
                txtEstado.textContent = j.estado === 'parcial' ? 'Completado con errores' : 'Completado';
                clearInterval(pollTimer);
                pollTimer = null;
                return;
            }

            if (j.estado === 'error') {
                elError.textContent = j.error || 'Error en el lote.';
                elError.classList.remove('hidden');
                clearInterval(pollTimer);
                pollTimer = null;
            }
        } catch (err) {
            // ignore
        }
    }

    if (formLote) {
        formLote.addEventListener('submit', async (e) => {
            e.preventDefault();
            btnLote.disabled = true;
            elError.classList.add('hidden');
            const fd = new FormData(formLote);
            try {
                const resp = await fetch('{{ route('cliente.lote.iniciar') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '', 'Accept': 'application/json' },
                    body: fd,
                });
                const j = await resp.json();
                if (!resp.ok || !j.ok) {
                    elError.textContent = j.mensaje || (j.errores ? Object.values(j.errores).flat().join(' ') : 'Error');
                    elError.classList.remove('hidden');
                    return;
                }
                prog.classList.remove('hidden');
                pct.textContent = '0%';
                barra.style.width = '0%';
                elOk.textContent = '0';
                elErr.textContent = '0';
                elTotal.textContent = '0';
                elCc.textContent = '0';
                elCj.textContent = '0';
                elZip.classList.add('hidden');
                txtEstado.textContent = 'Iniciando…';
                pollTimer = setInterval(() => poll(j.lote_id), 3000);
                poll(j.lote_id);
            } catch (err) {
                elError.textContent = 'Error de red.';
                elError.classList.remove('hidden');
            } finally {
                btnLote.disabled = false;
            }
        });
    }
})();

(() => {
    // Pago con Culqi (Yape / tarjeta) -> checkout -> redirige a Culqi.
    const btnPago = document.getElementById('btn-pago');
    const selectPlan = document.getElementById('p-plan');
    const estadoPago = document.getElementById('p-pago-estado');

    if (btnPago) {
        btnPago.addEventListener('click', async () => {
            const planId = selectPlan ? selectPlan.value : null;
            if (!planId) {
                if (estadoPago) estadoPago.textContent = 'Selecciona un plan.';
                return;
            }
            if (estadoPago) estadoPago.textContent = 'Creando checkout…';
            btnPago.disabled = true;
            try {
                const resp = await fetch('{{ route('pagos.checkout') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ plan_id: Number(planId) }),
                });
                const j = await resp.json();
                if (!resp.ok || !j.ok) {
                    if (estadoPago) estadoPago.textContent = j.mensaje || 'No se pudo iniciar el pago.';
                    return;
                }
                if (!j.url) {
                    if (estadoPago) estadoPago.textContent = 'Culqi no devolvió una URL de checkout.';
                    return;
                }
                if (estadoPago) estadoPago.textContent = 'Redirigiendo a Culqi…';
                window.location.href = j.url;
            } catch (err) {
                if (estadoPago) estadoPago.textContent = 'Error de red.';
            } finally {
                btnPago.disabled = false;
            }
        });
    }
})();
</script>
@endpush
@endsection