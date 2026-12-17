@php
    $roles = \App\Models\Cuenta::ROLES;
    $rolesEmpresa = \App\Models\Empresa::ROLES;
    $tipos = ['admin' => ['administrador de empresa', 'administradores de empresa'], 'operador' => ['operador', 'operadores']];
@endphp
<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Equipo</h1>
                <p class="text-sm text-byt-grey">Personas que usan la cuenta <strong>{{ $cuenta->nombre }}</strong>.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach ($cupos as $k => $c)<span class="px-3 py-1 rounded-full text-xs font-semibold bg-byt-mist text-byt-navy">{{ $c['usados'] }} de {{ $c['max'] }} {{ $tipos[$k][$c['max'] === 1 ? 0 : 1] }}</span>@endforeach
            </div>
        </div>

        @if ($ok)<p class="mt-4 text-sm bg-green-50 border border-green-200 text-green-800 rounded-xl p-3">{{ $ok }}</p>@endif
        @if ($error)<p class="mt-4 text-sm bg-red-50 border border-red-200 text-red-700 rounded-xl p-3">{{ $error }}</p>@endif

        <dl class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3 mt-5 text-xs text-byt-grey">
            @foreach (['Dueño' => 'Todo: empresas, plan, pagos y equipo. No ocupa lugar en el plan.',
                'Administrador de empresa' => 'Configura su empresa, vende, anula y maneja a su operador. No ve las demás empresas.',
                'Operador' => 'Vende, atiende clientes y consulta productos y compras de su empresa.',
                'Emisor' => 'Emite y anula en todas las empresas; administra clientes y productos.',
                'Solo lectura' => 'Ve y descarga de todas las empresas, sin cambiar nada.'] as $t => $d)
                <div class="rounded-xl bg-byt-mist p-3"><dt class="font-semibold text-byt-navy">{{ $t }}</dt><dd>{{ $d }}</dd></div>
            @endforeach
        </dl>
    </div>

    @if ($esDueno)
        <form wire:submit="invitar" class="bg-white rounded-2xl border border-byt-line p-6">
            <h2 class="font-semibold text-byt-navy">Invitar a alguien</h2>
            @if ($cupos['admin']['libres'] < 1 && $cupos['operador']['libres'] < 1)
                <p class="text-sm text-byt-grey mt-2">{{ $cupos['operador']['max'] === 0 ? 'Necesitas un plan vigente para sumar usuarios.' : 'Tu plan ya no tiene lugares libres.' }}
                    <a href="{{ route('app.plan') }}" class="underline text-byt-navy">Ver planes</a></p>
            @else
                <div class="flex flex-wrap items-end gap-3 mt-3">
                    <div class="grow max-w-sm"><label class="byt-label" for="inv-email">Correo</label>
                        <input id="inv-email" wire:model="email" type="email" class="byt-input" maxlength="150" placeholder="persona@empresa.com" required></div>
                    <div><label class="byt-label" for="inv-rol">Rol</label>
                        <select id="inv-rol" wire:model.live="rol" class="byt-input">
                            <optgroup label="Solo una empresa"><option value="operador">Operador</option><option value="admin">Administrador de empresa</option></optgroup>
                            <optgroup label="Todas las empresas"><option value="emisor">Emisor</option><option value="lectura">Solo lectura</option></optgroup>
                        </select></div>
                    @if (isset($rolesEmpresa[$rol]) && $empresas->count() > 1)
                        <div><label class="byt-label" for="inv-empresa">Empresa</label>
                            <select id="inv-empresa" wire:model="empresaId" class="byt-input"><option value="">Elige la empresa</option>
                                @foreach ($empresas as $e)<option value="{{ $e->id }}">{{ $e->nombreVisible() }}</option>@endforeach
                            </select></div>
                    @endif
                    <button type="submit" wire:loading.attr="disabled" class="btn-byt">Enviar invitación</button>
                </div>
                <p class="text-xs text-byt-grey mt-2">Le llegará un enlace por correo, válido por {{ \App\Models\Invitacion::DIAS_VIGENCIA }} días.</p>
            @endif
        </form>
    @endif

    <div class="bg-white rounded-2xl border border-byt-line overflow-x-auto">
        <table class="w-full text-sm min-w-[560px]">
            <thead class="text-left text-xs uppercase tracking-wide text-byt-grey bg-byt-mist border-b border-byt-line">
                <tr><th class="py-3 px-4">Usuario</th><th class="pr-3">Rol</th><th class="pr-4"></th></tr>
            </thead>
            <tbody>
                @foreach ($miembros as $m)
                    @php $esElDueno = $m->pivot->rol === 'dueno'; $soyYo = $m->id === auth()->id(); @endphp
                    <tr wire:key="m-{{ $m->id }}" class="border-b border-byt-line/60">
                        <td class="py-3 px-4"><p class="font-semibold text-byt-navy">{{ $m->name }} @if ($soyYo)<span class="text-xs font-normal text-byt-grey">(tú)</span>@endif</p>
                            <p class="text-xs text-byt-grey">{{ $m->email }}</p></td>
                        <td class="py-3 pr-3">
                            @if ($m->pivot->rol === 'empresa')
                                @forelse ($m->empresasAsignadas as $e)
                                    <p>{{ $rolesEmpresa[$e->pivot->rol] ?? $e->pivot->rol }} <span class="text-xs text-byt-grey">· {{ $e->nombreVisible() }}</span></p>
                                @empty
                                    <span class="text-byt-grey">Sin empresa asignada</span>
                                @endforelse
                            @else
                                {{ $roles[$m->pivot->rol] ?? $m->pivot->rol }}
                            @endif
                        </td>
                        <td class="py-3 pr-4 text-right whitespace-nowrap space-x-2">
                            @if ($esDueno && ! $esElDueno)
                                <button type="button" wire:click="editarAcceso({{ $m->id }})" class="text-byt-navy font-semibold">Cambiar acceso</button>
                                <button type="button" wire:click="$set('traspasoA', {{ $m->id }})" class="text-byt-grey hover:text-byt-navy">Hacer dueño</button>
                                <button type="button" wire:click="quitar({{ $m->id }})" wire:confirm="¿Quitar a {{ $m->name }} de la cuenta? Ya no podrá ingresar." class="text-red-700">Quitar</button>
                            @elseif ($soyYo && ! $esElDueno)
                                <button type="button" wire:click="salir" wire:confirm="¿Salir de la cuenta {{ $cuenta->nombre }}? Necesitarás otra invitación para volver." class="text-red-700">Salir de la cuenta</button>
                            @endif
                        </td>
                    </tr>
                    @if ($accesoDe === $m->id)
                        <tr wire:key="a-{{ $m->id }}" class="bg-byt-mist/60 border-b border-byt-line/60">
                            <td colspan="3" class="px-4 py-4">
                                <form wire:submit="guardarAcceso" class="space-y-3 max-w-xl">
                                    <div><label class="byt-label" for="acceso-rol">Acceso de {{ $m->name }}</label>
                                        <select id="acceso-rol" wire:model.live="accesoRol" class="byt-input">
                                            <option value="empresa">Solo las empresas que elija</option>
                                            <option value="emisor">Todas las empresas: emisor</option>
                                            <option value="lectura">Todas las empresas: solo lectura</option>
                                        </select></div>
                                    @if ($accesoRol === 'empresa')
                                        @foreach ($empresas as $e)
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <label for="acceso-{{ $e->id }}">{{ $e->nombreVisible() }}</label>
                                                <select id="acceso-{{ $e->id }}" wire:model="accesoEmpresas.{{ $e->id }}" class="byt-input !py-1.5 max-w-60">
                                                    <option value="">Sin acceso</option>
                                                    @foreach ($rolesEmpresa as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                                                </select>
                                            </div>
                                        @endforeach
                                    @endif
                                    <div class="flex gap-2"><button type="submit" class="btn-byt">Guardar</button>
                                        <button type="button" wire:click="cerrarAcceso" class="btn-byt-outline">Cancelar</button></div>
                                </form>
                            </td>
                        </tr>
                    @endif
                    @if ($traspasoA === $m->id)
                        <tr wire:key="t-{{ $m->id }}" class="bg-amber-50/70 border-b border-byt-line/60">
                            <td colspan="3" class="px-4 py-3 text-sm">
                                <p class="text-amber-900"><strong>{{ $m->name }}</strong> pasará a ser el dueño: controlará el plan, los pagos, las empresas y el equipo. Tú quedarás como emisor y no podrás deshacerlo.</p>
                                <div class="flex gap-2 mt-3">
                                    <button type="button" wire:click="traspasar" class="btn-byt">Traspasar la cuenta</button>
                                    <button type="button" wire:click="$set('traspasoA', null)" class="btn-byt-outline">Cancelar</button>
                                </div>
                            </td>
                        </tr>
                    @endif
                @endforeach
                @foreach ($invitaciones as $inv)
                    <tr wire:key="i-{{ $inv->id }}" class="border-b border-byt-line/60 text-byt-grey">
                        <td class="py-3 px-4"><p>{{ $inv->email }}</p><p class="text-xs">Invitación pendiente · vence {{ $inv->expira_at->format('d/m/Y') }}</p></td>
                        <td class="py-3 pr-3">{{ $inv->rolNombre() }}@if ($inv->empresa) <span class="text-xs">· {{ $inv->empresa->nombreVisible() }}</span>@endif</td>
                        <td class="py-3 pr-4 text-right">
                            @if ($esDueno)<button type="button" wire:click="cancelar({{ $inv->id }})" class="text-red-700">Cancelar</button>@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
