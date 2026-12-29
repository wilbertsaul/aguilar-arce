@extends('layouts.app')

@section('title', 'Invitación · BYT SOLUTION')

@section('content')
<section class="py-16 bg-byt-mist min-h-[70vh]">
    <div class="max-w-md mx-auto px-gutter">
        <div class="bg-white rounded-2xl border border-byt-line shadow-xl p-8">
            <div class="text-center">
                <span class="material-symbols-outlined text-5xl text-byt-navy">group_add</span>
                <h1 class="font-byt font-extrabold text-2xl text-byt-navy mt-2">Invitación al equipo</h1>
            </div>

            @if ($cuenta && ! ($motivo && ! $invitacion?->vigente()))
                <p class="text-sm text-byt-grey mt-3 text-center">Te invitaron a <strong class="text-byt-navy">{{ $invitacion->destino() }}</strong>
                    con el rol <strong class="text-byt-navy">{{ $rol }}</strong>.</p>
            @endif

            @if ($motivo)
                <p class="mt-5 text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3">{{ $motivo }}</p>
                @if ($usuario && $invitacion?->vigente())
                    <form method="POST" action="{{ route('cliente.logout') }}" class="mt-4">@csrf
                        <button class="btn-byt-outline w-full">Cerrar sesión</button></form>
                @endif
            @else
                @error('invitacion')<p class="mt-5 text-sm bg-red-50 border border-red-200 text-red-700 rounded-xl p-3">{{ $message }}</p>@enderror

                @if ($usuario)
                    <form method="POST" action="{{ route('invitacion.aceptar', $token) }}" class="mt-6">@csrf
                        <button class="btn-byt w-full">Aceptar e ingresar</button></form>
                @elseif ($existe)
                    <p class="text-sm text-byt-grey mt-5 text-center">Ya tienes un usuario con <strong>{{ $invitacion->email }}</strong>. Inicia sesión para aceptar.</p>
                    <a href="{{ route('cliente.login') }}" class="btn-byt w-full mt-4 justify-center">Iniciar sesión</a>
                @else
                    <form method="POST" action="{{ route('invitacion.registro', $token) }}" class="mt-6 space-y-4">@csrf
                        <div><label class="byt-label">Correo electrónico</label><input value="{{ $invitacion->email }}" class="byt-input" disabled>
                            <p class="text-xs text-byt-grey mt-1"><strong>Con este correo iniciarás sesión.</strong> No hay un nombre de usuario aparte.</p></div>
                        <div><label class="byt-label" for="name">Tu nombre</label><input id="name" name="name" value="{{ old('name') }}" class="byt-input" required maxlength="120" autocomplete="name">
                            <p class="text-xs text-byt-grey mt-1">Así te verá el equipo. No se usa para iniciar sesión.</p>
                            @error('name')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                        <div><label class="byt-label" for="password">Contraseña</label><input id="password" name="password" type="password" class="byt-input" required autocomplete="new-password">
                            @error('password')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                            <p class="text-xs text-byt-grey mt-1">Mínimo 8 caracteres, con letras y números.</p></div>
                        <div><label class="byt-label" for="password_confirmation">Repite la contraseña</label><input id="password_confirmation" name="password_confirmation" type="password" class="byt-input" required autocomplete="new-password"></div>
                        <button class="btn-byt w-full">Crear mi acceso y aceptar</button>
                    </form>
                @endif
            @endif
        </div>
    </div>
</section>
@endsection
