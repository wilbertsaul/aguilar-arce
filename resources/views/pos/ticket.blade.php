@php
    $c = $comprobante;
    $m = fn ($n) => number_format((float) $n, 2);
    $beta = ! $empresa->produccion;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex">
    <title>Ticket {{ $c ? $c->numeroCompleto() : $venta->numeroInterno() }}</title>
    <style>
        @page { size: {{ $ancho }}mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Courier New', monospace; font-size: {{ $ancho === 58 ? '10px' : '11.5px' }}; color: #000; }
        .t { width: {{ $ancho }}mm; padding: 3mm {{ $ancho === 58 ? '2mm' : '4mm' }}; margin: 0 auto; }
        .c { text-align: center; } .r { text-align: right; } .b { font-weight: bold; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; } td { vertical-align: top; padding: 1px 0; }
        img.logo { max-width: 70%; max-height: 22mm; display: block; margin: 0 auto 4px; }
        img.qr { width: 26mm; height: 26mm; display: block; margin: 6px auto; }
        .beta { border: 1px solid #000; padding: 3px; margin: 6px 0; text-align: center; font-weight: bold; }
        .acciones { text-align: center; margin: 10px 0; font-family: sans-serif; }
        .acciones button { padding: 8px 16px; font-size: 14px; }
        @media print { .acciones { display: none; } }
    </style>
</head>
<body onload="window.print()">
<div class="t">
    @if ($empresa->logo_path)<img class="logo" src="{{ $empresa->logoUrl() }}" alt="">@endif
    <div class="c b">{{ $empresa->nombreVisible() }}</div>
    @if ($empresa->nombre_comercial && $empresa->nombre_comercial !== $empresa->razon_social)<div class="c">{{ $empresa->razon_social }}</div>@endif
    <div class="c">RUC {{ $empresa->ruc }}</div>
    @if ($empresa->direccion)<div class="c">{{ $empresa->direccion }}</div>@endif
    <hr>
    @if ($c)
        <div class="c b">{{ mb_strtoupper($c->tipoNombre()) }} ELECTRÓNICA</div>
        <div class="c b">{{ $c->numeroCompleto() }}</div>
    @else
        <div class="c b">NOTA DE VENTA {{ $venta->numeroInterno() }}</div>
        <div class="c b">NO ES COMPROBANTE DE PAGO</div>
    @endif
    @if ($beta)<div class="beta">SIN VALIDEZ · AMBIENTE DE PRUEBAS SUNAT</div>@endif
    <div>Fecha: {{ $venta->created_at->format('d/m/Y H:i') }}</div>
    <div>Cliente: {{ $venta->cli_nombre }}</div>
    @if ($venta->cli_tipo_doc !== '0')<div>{{ $venta->cli_tipo_doc === '6' ? 'RUC' : 'DOC' }}: {{ $venta->cli_num_doc }}</div>@endif
    <div>Atendió: {{ $venta->user->name }} · {{ $venta->numeroInterno() }}</div>
    <hr>
    <table>
        @foreach ($venta->items as $i)
            <tr><td colspan="2">{{ $i->descripcion }}</td></tr>
            <tr><td>{{ \App\Services\Pos\StockService::formato($i->cantidad) }} x {{ number_format($i->precio_lista, 2) }}</td><td class="r">{{ $m($i->cantidad * $i->precio_lista) }}</td></tr>
            @if ($i->descuento > 0)<tr><td>  Descuento</td><td class="r">-{{ $m($i->descuento) }}</td></tr>@endif
        @endforeach
    </table>
    <hr>
    <table>
        @if ($c)
            @if ($c->op_gravadas > 0)<tr><td>Op. gravadas</td><td class="r">{{ $m($c->op_gravadas) }}</td></tr>@endif
            @if ($c->op_exoneradas > 0)<tr><td>Op. exoneradas</td><td class="r">{{ $m($c->op_exoneradas) }}</td></tr>@endif
            @if ($c->op_inafectas > 0)<tr><td>Op. inafectas</td><td class="r">{{ $m($c->op_inafectas) }}</td></tr>@endif
            @if ($c->igv > 0)<tr><td>IGV {{ rtrim(rtrim(number_format($c->tasaIgv() ?? 18, 2), '0'), '.') }}%</td><td class="r">{{ $m($c->igv) }}</td></tr>@endif
        @endif
        @if ($venta->descuento > 0)<tr><td>Descuentos</td><td class="r">{{ $m($venta->descuento) }}</td></tr>@endif
        <tr class="b"><td>TOTAL S/</td><td class="r">{{ $m($venta->total) }}</td></tr>
        @foreach ($venta->pagos as $p)
            <tr><td>{{ $p->medioNombre() }}@if ($p->operacion) ({{ $p->operacion }})@endif</td><td class="r">{{ $m($p->medio === 'efectivo' ? $p->monto + $venta->vuelto : $p->monto) }}</td></tr>
        @endforeach
        @if ($venta->vuelto > 0)<tr><td>Vuelto</td><td class="r">{{ $m($venta->vuelto) }}</td></tr>@endif
    </table>
    @if ($c)
        <hr>
        @if ($qr)<img class="qr" src="{{ $qr }}" alt="">@endif
        @if ($c->hash)<div class="c">Hash: {{ $c->hash }}</div>@endif
        <div class="c">Representación impresa de la {{ mb_strtolower($c->tipoNombre()) }} electrónica.</div>
        @if (! $c->hash)<div class="c">Comprobante en envío a SUNAT.</div>@endif
    @endif
    @if ($empresa->ticket_pie)<hr><div class="c">{{ $empresa->ticket_pie }}</div>@endif
    <div class="acciones"><button type="button" onclick="window.print()">Imprimir</button> <button type="button" onclick="window.close()">Cerrar</button></div>
</div>
</body>
</html>
