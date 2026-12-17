@php $m = fn ($n) => number_format((float) $n, 2); @endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
    table { width: 100%; border-collapse: collapse; }
    .cab td { vertical-align: top; }
    .caja { border: 1px solid #333; padding: 8px; text-align: center; }
    .caja .t { font-size: 13px; font-weight: bold; }
    .det th { background: #eee; border: 1px solid #999; padding: 4px; font-size: 9px; }
    .det td { border: 1px solid #ccc; padding: 4px; }
    .r { text-align: right; } .c { text-align: center; }
    .tot td { padding: 3px 4px; } .tot .b { font-weight: bold; font-size: 12px; }
    .nota { margin-top: 12px; font-size: 9px; color: #444; }
</style>
</head>
<body>
<table class="cab">
    <tr>
        <td style="width:62%">
            @if ($logo)<img src="{{ $logo }}" style="max-height:60px; max-width:200px"><br>@endif
            <strong style="font-size:12px">{{ $empresa->razon_social }}</strong><br>
            @if ($empresa->nombre_comercial && $empresa->nombre_comercial !== $empresa->razon_social){{ $empresa->nombre_comercial }}<br>@endif
            {{ $empresa->direccion }}<br>
            @if ($empresa->telefono)Tel. {{ $empresa->telefono }}@endif @if ($empresa->email) · {{ $empresa->email }}@endif
        </td>
        <td style="width:38%">
            <div class="caja">
                <div>RUC {{ $empresa->ruc }}</div>
                <div class="t">COTIZACIÓN</div>
                <div class="t">{{ $c->numeroInterno() }}</div>
            </div>
        </td>
    </tr>
</table>
<br>
<table>
    <tr><td style="width:15%"><strong>Cliente:</strong></td><td>{{ $c->cli_nombre }}</td><td style="width:15%"><strong>Fecha:</strong></td><td style="width:20%">{{ $c->created_at->format('d/m/Y') }}</td></tr>
    <tr><td><strong>{{ $c->cli_tipo_doc === '6' ? 'RUC' : 'Documento' }}:</strong></td><td>{{ $c->cli_tipo_doc === '0' ? '—' : $c->cli_num_doc }}</td><td><strong>Válida hasta:</strong></td><td>{{ $c->vence->format('d/m/Y') }}</td></tr>
    <tr><td><strong>Atendió:</strong></td><td>{{ $c->user->name }}</td><td><strong>Moneda:</strong></td><td>Soles</td></tr>
</table>
<br>
<table class="det">
    <thead><tr><th style="width:8%">Cant.</th><th style="width:10%">Unidad</th><th>Descripción</th><th style="width:13%">P. unit.</th><th style="width:11%">Desc.</th><th style="width:13%">Importe</th></tr></thead>
    <tbody>
        @foreach ($c->items as $i)
            <tr>
                <td class="c">{{ \App\Services\Pos\StockService::formato($i->cantidad) }}</td>
                <td class="c">{{ \App\Models\ComprobanteItem::UNIDADES[$i->unidad] ?? $i->unidad }}</td>
                <td>{{ $i->descripcion }}</td>
                <td class="r">{{ number_format($i->precio_lista, 2) }}</td>
                <td class="r">{{ $i->descuento > 0 ? $m($i->descuento) : '' }}</td>
                <td class="r">{{ $m($i->total) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<table class="tot" style="width:40%; margin-left:60%; margin-top:6px">
    <tr><td>Subtotal</td><td class="r">{{ $m($c->subtotal) }}</td></tr>
    @if ($c->descuento > 0)<tr><td>Descuentos</td><td class="r">-{{ $m($c->descuento) }}</td></tr>@endif
    <tr><td class="b">TOTAL S/</td><td class="r b">{{ $m($c->total) }}</td></tr>
</table>
<p><strong>SON:</strong> {{ $son }}</p>
@if ($c->observacion)<p><strong>Observación:</strong> {{ $c->observacion }}</p>@endif
<p class="nota">Precios incluyen IGV cuando corresponde. Esta cotización no es un comprobante de pago ni reserva stock. Los precios se respetan hasta la fecha de vigencia, sujeto a disponibilidad.</p>
@if ($empresa->ticket_pie)<p class="nota">{{ $empresa->ticket_pie }}</p>@endif
</body>
</html>
