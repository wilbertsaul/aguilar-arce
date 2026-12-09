@extends('layouts.app')

@section('title', 'Planes de facturación electrónica · BYT SOLUTION')
@section('meta_description', 'Emite facturas, boletas y notas de crédito electrónicas a SUNAT y descarga tus compras. Prueba gratis 15 días y planes Básico, Intermedio y Avanzado.')

@section('content')
<section class="py-14 bg-byt-mist min-h-[70vh]">
    <div class="max-w-6xl mx-auto px-gutter">
        <div class="text-center max-w-2xl mx-auto mb-8">
            <h1 class="font-byt font-extrabold text-3xl md:text-4xl text-byt-navy">Facturación electrónica SUNAT</h1>
            <p class="text-byt-grey mt-3">Emite facturas, boletas y notas de crédito desde tus empresas y descarga los comprobantes de tus compras. Paga con tarjeta o Yape.</p>
        </div>

        @if (session('error'))
            <div class="max-w-xl mx-auto mb-6 bg-red-50 border border-red-200 rounded-xl p-3 text-sm text-red-700 text-center">{{ session('error') }}</div>
        @endif

        @if ($prueba)
            <div class="max-w-4xl mx-auto mb-8 rounded-2xl border border-teal-300 bg-teal-50 p-6 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p class="font-byt font-extrabold text-xl text-byt-navy">Pruébalo gratis {{ \App\Models\Plan::DIAS_PRUEBA }} días</p>
                    <p class="text-sm text-byt-grey mt-1">Sin tarjeta. {{ collect($prueba->beneficios)->except(0)->implode(' · ') }}.</p>
                </div>
                @auth
                    <a href="{{ route('app.plan') }}" class="btn-byt whitespace-nowrap">Empezar prueba gratis</a>
                @else
                    <a href="{{ route('registro', ['plan' => $prueba->slug]) }}" class="btn-byt whitespace-nowrap">Empezar prueba gratis</a>
                @endauth
            </div>
        @endif

        <div class="flex justify-center mb-8">
            <div class="inline-flex rounded-xl border border-byt-line bg-white p-1 text-sm">
                <button type="button" id="ver-mensual" class="px-4 py-1.5 rounded-lg bg-byt-navy text-white">Mensual</button>
                <button type="button" id="ver-anual" class="px-4 py-1.5 rounded-lg text-byt-navy">Anual (paga 10 meses)</button>
            </div>
        </div>

        @foreach (['mensual' => $mensuales, 'anual' => $anuales] as $periodo => $lista)
            <div id="planes-{{ $periodo }}" class="grid md:grid-cols-3 gap-6 {{ $periodo === 'anual' ? 'hidden' : '' }}">
                @forelse ($lista as $p)
                    <div class="bg-white rounded-2xl border p-6 flex flex-col {{ $p->destacado ? 'border-byt-navy ring-1 ring-byt-navy' : 'border-byt-line' }}">
                        @if ($p->destacado)<span class="self-start text-xs font-semibold bg-byt-navy text-white rounded-full px-3 py-0.5 mb-2">Recomendado</span>@endif
                        <h2 class="font-byt font-bold text-xl text-byt-navy">{{ $p->nombre }}</h2>
                        <p class="mt-2"><span class="font-byt font-extrabold text-4xl text-byt-navy">{{ $p->precioFormateado() }}</span>
                            <span class="text-byt-grey">/ {{ $periodo === 'anual' ? 'año' : 'mes' }}</span></p>
                        <ul class="mt-5 space-y-2 text-sm flex-1">
                            @foreach ($p->beneficios ?? [] as $b)
                                <li class="flex gap-2"><span class="material-symbols-outlined text-[18px] text-teal-600">check</span>{{ $b }}</li>
                            @endforeach
                        </ul>
                        @if ((float) $p->precio > 2000)
                            <p class="text-xs text-byt-grey mt-3">Solo tarjeta: supera el tope de Yape (S/ 2,000).</p>
                        @endif
                        @auth
                            <a href="{{ route('app.plan') }}" class="btn-byt w-full mt-5 text-center">Elegir plan</a>
                        @else
                            <a href="{{ route('registro', ['plan' => $p->slug]) }}" class="btn-byt w-full mt-5 text-center">Crear mi cuenta</a>
                        @endauth
                    </div>
                @empty
                    <p class="md:col-span-3 text-center text-byt-grey">Pronto publicaremos los planes.</p>
                @endforelse
            </div>
        @endforeach

        <p class="text-center text-sm text-byt-grey mt-8">¿Ya tienes cuenta? <a href="{{ route('cliente.login') }}" class="text-byt-navy font-semibold underline">Inicia sesión</a></p>
    </div>
</section>

@push('scripts')
<script>
(() => {
    const bm = document.getElementById('ver-mensual'), ba = document.getElementById('ver-anual');
    const pm = document.getElementById('planes-mensual'), pa = document.getElementById('planes-anual');
    const activar = (anual) => {
        pm.classList.toggle('hidden', anual); pa.classList.toggle('hidden', !anual);
        bm.className = 'px-4 py-1.5 rounded-lg ' + (anual ? 'text-byt-navy' : 'bg-byt-navy text-white');
        ba.className = 'px-4 py-1.5 rounded-lg ' + (anual ? 'bg-byt-navy text-white' : 'text-byt-navy');
    };
    bm.addEventListener('click', () => activar(false));
    ba.addEventListener('click', () => activar(true));
})();
</script>
@endpush
@endsection
