@extends('layouts.app')

@section('title', 'Crear cuenta · BYT SOLUTION')

@section('content')
<section class="py-14 bg-byt-mist min-h-[70vh]">
    <div class="max-w-xl mx-auto px-gutter">
        <div class="bg-white rounded-2xl border border-byt-line shadow-xl p-8">
            <h1 class="font-byt font-extrabold text-2xl text-byt-navy">Crear cuenta</h1>
            @if ($plan->esPrueba())
                <p class="text-sm text-byt-grey mt-1">Plan elegido: <strong class="text-byt-navy">Prueba gratuita · {{ \App\Models\Plan::DIAS_PRUEBA }} días, sin tarjeta</strong>
                    · <a href="{{ route('planes') }}" class="underline">ver planes</a></p>
                <p class="text-xs text-byt-grey mt-2">La prueba empieza al verificar tu correo. Emite solo en el ambiente beta de SUNAT (sin validez tributaria) y se usa una vez por DNI/RUC.</p>
            @else
                <p class="text-sm text-byt-grey mt-1">Plan elegido: <strong class="text-byt-navy">{{ $plan->nombre }} ({{ $plan->periodicidad }}) · {{ $plan->precioFormateado() }}</strong>
                    · <a href="{{ route('planes') }}" class="underline">cambiar</a></p>
            @endif

            @if ($errors->any())
                <div class="mt-4 bg-red-50 border border-red-200 rounded-xl p-3 text-sm text-red-700">
                    <ul class="list-disc pl-4">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif

            <form method="POST" action="{{ route('registro.store') }}" class="space-y-4 mt-6">
                @csrf
                <input type="hidden" name="plan" value="{{ $plan->slug }}">

                <fieldset class="space-y-4">
                    <div>
                        <label class="byt-label" for="name">Tu nombre</label>
                        <input id="name" name="name" class="byt-input" value="{{ old('name') }}" required maxlength="120" autocomplete="name">
                        <p class="text-xs text-byt-grey mt-1">Así te verá tu equipo. No se usa para iniciar sesión.</p>
                    </div>
                    <div>
                        <label class="byt-label" for="email">Correo electrónico</label>
                        <input id="email" name="email" type="email" class="byt-input" value="{{ old('email') }}" required autocomplete="email">
                        <p class="text-xs text-byt-grey mt-1"><strong>Con este correo iniciarás sesión.</strong> No hay un nombre de usuario aparte.</p>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-4">
                        <div>
                            <label class="byt-label" for="password">Contraseña</label>
                            <input id="password" name="password" type="password" class="byt-input" required minlength="8" autocomplete="new-password">
                        </div>
                        <div>
                            <label class="byt-label" for="password_confirmation">Repetir contraseña</label>
                            <input id="password_confirmation" name="password_confirmation" type="password" class="byt-input" required autocomplete="new-password">
                        </div>
                    </div>
                    <p class="text-xs text-byt-grey -mt-2">Mínimo 8 caracteres, con letras y números.</p>
                </fieldset>

                <fieldset class="space-y-4 pt-2">
                    <legend class="font-semibold text-byt-navy text-sm mb-1">Datos para tu comprobante de pago</legend>
                    <div class="grid sm:grid-cols-[140px_1fr] gap-4">
                        <div>
                            <label class="byt-label" for="fact_tipo_doc">Comprobante</label>
                            <select id="fact_tipo_doc" name="fact_tipo_doc" class="byt-input">
                                <option value="6" @selected(old('fact_tipo_doc', '6') === '6')>Factura (RUC)</option>
                                <option value="1" @selected(old('fact_tipo_doc') === '1')>Boleta (DNI)</option>
                            </select>
                        </div>
                        <div>
                            <label class="byt-label" for="fact_num_doc">RUC o DNI</label>
                            <input id="fact_num_doc" name="fact_num_doc" class="byt-input" value="{{ old('fact_num_doc') }}" required inputmode="numeric" maxlength="11">
                        </div>
                    </div>
                    <div>
                        <label class="byt-label" for="fact_nombre">Razón social o nombre</label>
                        <input id="fact_nombre" name="fact_nombre" class="byt-input" value="{{ old('fact_nombre') }}" required maxlength="200">
                    </div>
                    <div>
                        <label class="byt-label" for="fact_direccion">Dirección fiscal <span class="text-byt-grey font-normal">(obligatoria para factura)</span></label>
                        <input id="fact_direccion" name="fact_direccion" class="byt-input" value="{{ old('fact_direccion') }}" maxlength="250">
                    </div>
                </fieldset>

                <label class="flex items-start gap-2 text-sm text-byt-grey">
                    <input type="checkbox" name="acepto" value="1" class="mt-1" @checked(old('acepto'))>
                    Acepto los términos del servicio y el tratamiento de mis datos para la prestación del servicio.
                </label>

                <button type="submit" class="btn-byt w-full">{{ $plan->esPrueba() ? 'Crear cuenta y empezar la prueba' : 'Crear cuenta y continuar al pago' }}</button>
            </form>

            <p class="text-center text-sm text-byt-grey mt-6">¿Ya tienes cuenta? <a href="{{ route('cliente.login') }}" class="text-byt-navy font-semibold underline">Inicia sesión</a></p>
        </div>
    </div>
</section>
@endsection
