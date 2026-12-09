@extends('layouts.app')

@section('title', 'Verifica tu correo · BYT SOLUTION')

@section('content')
<section class="py-16 bg-byt-mist min-h-[70vh]">
    <div class="max-w-md mx-auto px-gutter">
        <div class="bg-white rounded-2xl border border-byt-line shadow-xl p-8 text-center">
            <span class="material-symbols-outlined text-5xl text-byt-navy">mark_email_unread</span>
            <h1 class="font-byt font-extrabold text-2xl text-byt-navy mt-2">Verifica tu correo</h1>
            <p class="text-sm text-byt-grey mt-3">Te enviamos un enlace a <strong>{{ auth()->user()->email }}</strong>. Ábrelo para activar tu cuenta y {{ auth()->user()->cuenta()?->prueba_solicitada ? 'empezar tu prueba gratuita' : 'continuar con el pago de tu plan' }}.</p>

            @if (session('ok'))
                <div class="mt-4 bg-green-50 border border-green-200 rounded-xl p-3 text-sm text-green-800">{{ session('ok') }}</div>
            @endif

            <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
                @csrf
                <button type="submit" class="btn-byt-outline w-full">Reenviar enlace</button>
            </form>
            <p class="text-xs text-byt-grey mt-4">¿No llega? Revisa la carpeta de spam.</p>
        </div>
    </div>
</section>
@endsection
