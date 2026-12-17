<div class="space-y-6">
    <div class="bg-white rounded-2xl border border-byt-line p-6">
        <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Equipo</h1>
        <p class="text-sm text-byt-grey">Personas que trabajan en {{ $empresas->count() === 1 ? $empresas->first()->nombreVisible() : 'tus empresas' }}. El operador vende, atiende clientes y consulta productos y compras.</p>
        @if ($ok)<p class="mt-4 text-sm bg-green-50 border border-green-200 text-green-800 rounded-xl p-3">{{ $ok }}</p>@endif
        @if ($error)<p class="mt-4 text-sm bg-red-50 border border-red-200 text-red-700 rounded-xl p-3">{{ $error }}</p>@endif
    </div>

    <form wire:submit="invitar" class="bg-white rounded-2xl border border-byt-line p-6">
        <h2 class="font-semibold text-byt-navy">Invitar a un operador</h2>
        @if ($libres < 1)
            <p class="text-sm text-byt-grey mt-2">El plan ya no tiene lugares para operadores. Consulta con el dueño de la cuenta.</p>
        @else
            <div class="flex flex-wrap items-end gap-3 mt-3">
                <div class="grow max-w-sm"><label class="byt-label" for="inv-email">Correo</label>
                    <input id="inv-email" wire:model="email" type="email" class="byt-input" maxlength="150" placeholder="persona@empresa.com" required></div>
                @if ($empresas->count() > 1)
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

    @foreach ($empresas as $e)
        <div wire:key="eq-{{ $e->id }}" class="bg-white rounded-2xl border border-byt-line p-5">
            <h2 class="font-semibold text-byt-navy">{{ $e->nombreVisible() }}</h2>
            <ul class="mt-3 divide-y divide-byt-line/60 text-sm">
                @foreach ($e->usuarios as $u)
                    <li wire:key="eq-{{ $e->id }}-{{ $u->id }}" class="py-3 flex flex-wrap items-center justify-between gap-2">
                        <div><p class="font-semibold text-byt-navy">{{ $u->name }} @if ($u->id === auth()->id())<span class="text-xs font-normal text-byt-grey">(tú)</span>@endif</p>
                            <p class="text-xs text-byt-grey">{{ $u->email }} · {{ \App\Models\Empresa::ROLES[$u->pivot->rol] ?? $u->pivot->rol }}</p></div>
                        @if ($u->pivot->rol === 'operador')
                            <button type="button" wire:click="quitarOperador({{ $e->id }}, {{ $u->id }})" wire:confirm="¿Quitar a {{ $u->name }} de {{ $e->nombreVisible() }}?" class="text-red-700">Quitar</button>
                        @endif
                    </li>
                @endforeach
                @foreach ($invitaciones[$e->id] ?? [] as $inv)
                    <li wire:key="eqi-{{ $inv->id }}" class="py-3 flex flex-wrap items-center justify-between gap-2 text-byt-grey">
                        <div><p>{{ $inv->email }}</p><p class="text-xs">Invitación pendiente · vence {{ $inv->expira_at->format('d/m/Y') }}</p></div>
                        <button type="button" wire:click="cancelar({{ $inv->id }})" class="text-red-700">Cancelar</button>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</div>
