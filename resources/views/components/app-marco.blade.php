@props(['cuenta'])
@php
    // Con una sola empresa a la vista, el menú lleva su logo y su color.
    $mias = auth()->user()->empresasAccesibles()->limit(2)->get();
    $marca = $mias->count() === 1 ? $mias->first() : null;
    $color = preg_match('/^#[0-9a-f]{6}$/', (string) $marca?->color) ? $marca->color : null;
@endphp
<section class="py-10 bg-byt-mist min-h-[70vh] {{ $color ? 'marca-empresa' : '' }}" @if ($color) style="--marca: {{ $color }}" @endif>
    <div class="max-w-6xl mx-auto px-gutter grid md:grid-cols-[220px_1fr] gap-6 items-start">
        @include('app._nav', ['marca' => $marca])
        <div class="space-y-6 min-w-0">
            @foreach (['ok' => 'bg-green-50 border-green-200 text-green-800', 'error' => 'bg-red-50 border-red-200 text-red-700'] as $clave => $clases)
                @if (session($clave))
                    <div class="border rounded-xl p-3 text-sm {{ $clases }}">{{ session($clave) }}</div>
                @endif
            @endforeach
            {{ $slot }}
        </div>
    </div>
</section>
