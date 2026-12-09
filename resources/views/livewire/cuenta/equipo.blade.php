@php $roles = \App\Models\Cuenta::ROLES; @endphp
<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Equipo</h1>
                <p class="text-sm text-byt-grey">Personas que usan la cuenta <strong>{{ $cuenta->nombre }}</strong>.</p>
            </div>
            <span class="px-3 py-1 rounded-full text-xs font-semibold bg-byt-mist text-byt-navy">{{ $cupo['usados'] }} de {{ $cupo['max'] }} {{ $cupo['max'] === 1 ? 'usuario' : 'usuarios' }}</span>
        </div>

        @if ($ok)<p class="mt-4 text-sm bg-green-50 border border-green-200 text-green-800 rounded-xl p-3">{{ $ok }}</p>@endif
        @if ($error)<p class="mt-4 text-sm bg-red-50 border border-red-200 text-red-700 rounded-xl p-3">{{ $error }}</p>@endif

        <dl class="grid sm:grid-cols-3 gap-3 mt-5 text-xs text-byt-grey">
            <div class="rounded-xl bg-byt-mist p-3"><dt class="font-semibold text-byt-navy">Dueño</dt><dd>Todo: empresas, plan, pagos y equipo.</dd></div>
            <div class="rounded-xl bg-byt-mist p-3"><dt class="font-semibold text-byt-navy">Emisor</dt><dd>Emite y anula comprobantes; administra clientes y productos.</dd></div>
            <div class="rounded-xl bg-byt-mist p-3"><dt class="font-semibold text-byt-navy">Solo lectura</dt><dd>Ve y descarga, sin cambiar nada.</dd></div>
        </dl>
    </div>

    @if ($esDueno)
        <form wire:submit="invitar" class="bg-white rounded-2xl border border-byt-line p-6">
            <h2 class="font-semibold text-byt-navy">Invitar a alguien</h2>
            @if ($cupo['libres'] < 1)
                <p class="text-sm text-byt-grey mt-2">{{ $cupo['max'] === 0 ? 'Necesitas un plan vigente para sumar usuarios.' : 'Tu plan ya no tiene lugares libres.' }}
                    <a href="{{ route('app.plan') }}" class="underline text-byt-navy">Ver planes</a></p>
            @else
                <div class="flex flex-wrap items-end gap-3 mt-3">
                    <div class="grow max-w-sm"><label class="byt-label">Correo</label>
                        <input wire:model="email" type="email" class="byt-input" maxlength="150" placeholder="persona@empresa.com" required></div>
                    <div><label class="byt-label">Rol</label>
                        <select wire:model="rol" class="byt-input"><option value="emisor">Emisor</option><option value="lectura">Solo lectura</option></select></div>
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
                            @if ($esDueno && ! $esElDueno)
                                <select wire:change="cambiarRol({{ $m->id }}, $event.target.value)" class="byt-input !py-1.5 max-w-[160px]">
                                    <option value="emisor" @selected($m->pivot->rol === 'emisor')>Emisor</option>
                                    <option value="lectura" @selected($m->pivot->rol === 'lectura')>Solo lectura</option>
                                </select>
                            @else
                                {{ $roles[$m->pivot->rol] ?? $m->pivot->rol }}
                            @endif
                        </td>
                        <td class="py-3 pr-4 text-right whitespace-nowrap space-x-2">
                            @if ($esDueno && ! $esElDueno)
                                <button type="button" wire:click="$set('traspasoA', {{ $m->id }})" class="text-byt-grey hover:text-byt-navy">Hacer dueño</button>
                                <button type="button" wire:click="quitar({{ $m->id }})" wire:confirm="¿Quitar a {{ $m->name }} de la cuenta? Ya no podrá ingresar." class="text-red-700">Quitar</button>
                            @elseif ($soyYo && ! $esElDueno)
                                <button type="button" wire:click="salir" wire:confirm="¿Salir de la cuenta {{ $cuenta->nombre }}? Necesitarás otra invitación para volver." class="text-red-700">Salir de la cuenta</button>
                            @endif
                        </td>
                    </tr>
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
                        <td class="py-3 pr-3">{{ $roles[$inv->rol] ?? $inv->rol }}</td>
                        <td class="py-3 pr-4 text-right">
                            @if ($esDueno)<button type="button" wire:click="cancelar({{ $inv->id }})" class="text-red-700">Cancelar</button>@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
