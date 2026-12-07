<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $tipoNombre }} {{ $c['numero'] }}</title>
<style>
    @page { margin: 28px 32px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
    .aviso { background: #fff7ed; border: 1px solid #fdba74; color: #9a3412; padding: 6px 8px; font-size: 9px; margin-bottom: 12px; }
    table { width: 100%; border-collapse: collapse; }
    .cab td { vertical-align: top; }
    .emisor h1 { font-size: 14px; margin: 0 0 4px; color: #0b1f3a; }
    .caja { border: 2px solid #0b1f3a; text-align: center; padding: 10px; }
    .caja .ruc { font-size: 12px; font-weight: bold; }
    .caja .tipo { font-size: 12px; font-weight: bold; background: #0b1f3a; color: #fff; padding: 4px; margin: 6px 0; }
    .caja .num { font-size: 13px; font-weight: bold; }
    .bloque { border: 1px solid #d1d5db; padding: 8px; margin-top: 12px; }
    .bloque td { padding: 2px 4px; }
    .etq { color: #6b7280; width: 110px; }
    .items { margin-top: 12px; }
    .items th { background: #0b1f3a; color: #fff; padding: 5px; font-size: 9px; text-align: left; }
    .items td { border-bottom: 1px solid #e5e7eb; padding: 5px; }
    .num-col { text-align: right; white-space: nowrap; }
    .totales { width: 45%; margin-left: 55%; margin-top: 10px; }
    .totales td { padding: 3px 5px; }
    .totales .total td { font-weight: bold; font-size: 12px; border-top: 2px solid #0b1f3a; }
    .pie { margin-top: 18px; font-size: 8.5px; color: #6b7280; }
</style>
</head>
<body>
@php
    $fmt = fn ($n) => $n === null ? '—' : number_format((float) $n, 2, '.', ',');
    $docTipos = ['6' => 'RUC', '1' => 'DNI', '4' => 'C.E.', '7' => 'Pasaporte', '0' => 'Doc.'];
@endphp

<div class="aviso">
    <strong>Representación referencial generada a partir del XML — no es la representación impresa oficial.</strong>&nbsp;
    Documento generado por BYT SOLUTION a partir del XML del comprobante; no incluye código QR ni hash de SUNAT.
    El documento con validez legal es el XML firmado.
</div>

<table class="cab">
    <tr>
        <td class="emisor" style="width:62%">
            <h1>{{ $c['emisor']['razon_social'] ?? 'Emisor' }}</h1>
            @if ($c['emisor']['nombre_comercial'])<div>{{ $c['emisor']['nombre_comercial'] }}</div>@endif
            @if ($c['emisor']['direccion'])<div>{{ $c['emisor']['direccion'] }}</div>@endif
        </td>
        <td style="width:38%">
            <div class="caja">
                <div class="ruc">RUC {{ $c['emisor']['ruc'] ?? '—' }}</div>
                <div class="tipo">{{ mb_strtoupper($tipoNombre) }}</div>
                <div class="num">{{ $c['numero'] ?? '—' }}</div>
            </div>
        </td>
    </tr>
</table>

<div class="bloque">
    <table>
        <tr>
            <td class="etq">Cliente</td>
            <td>{{ $c['receptor']['nombre'] ?? '—' }}</td>
            <td class="etq">Fecha de emisión</td>
            <td>{{ \Carbon\Carbon::parse($c['fecha_emision'])->format('d/m/Y') }}{{ $c['hora_emision'] ? ' '.$c['hora_emision'] : '' }}</td>
        </tr>
        <tr>
            <td class="etq">{{ $docTipos[$c['receptor']['tipo_doc'] ?? ''] ?? 'Documento' }}</td>
            <td>{{ $c['receptor']['numero_doc'] ?? '—' }}</td>
            <td class="etq">Moneda</td>
            <td>{{ $c['moneda'] }}</td>
        </tr>
        @if ($c['receptor']['direccion'])
            <tr><td class="etq">Dirección</td><td colspan="3">{{ $c['receptor']['direccion'] }}</td></tr>
        @endif
        @if ($c['documento_referencia'])
            <tr><td class="etq">Doc. referencia</td><td colspan="3">{{ $c['documento_referencia'] }}</td></tr>
        @endif
    </table>
</div>

<table class="items">
    <thead>
        <tr>
            <th style="width:10%">Cant.</th>
            <th style="width:10%">Unidad</th>
            <th>Descripción</th>
            <th class="num-col" style="width:15%">V. unitario</th>
            <th class="num-col" style="width:15%">Importe</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($c['items'] as $item)
            <tr>
                <td>{{ rtrim(rtrim(number_format($item['cantidad'], 4, '.', ''), '0'), '.') }}</td>
                <td>{{ $item['unidad'] ?? '' }}</td>
                <td>{{ $item['descripcion'] }}</td>
                <td class="num-col">{{ $fmt($item['valor_unitario']) }}</td>
                <td class="num-col">{{ $fmt($item['importe']) }}</td>
            </tr>
        @empty
            <tr><td colspan="5">El XML no contiene líneas de detalle.</td></tr>
        @endforelse
    </tbody>
</table>

<table class="totales">
    <tr><td>Op. gravadas / valor de venta</td><td class="num-col">{{ $c['moneda'] }} {{ $fmt($c['subtotal']) }}</td></tr>
    <tr><td>IGV / impuestos</td><td class="num-col">{{ $c['moneda'] }} {{ $fmt($c['igv']) }}</td></tr>
    <tr class="total"><td>Importe total</td><td class="num-col">{{ $c['moneda'] }} {{ $fmt($c['total']) }}</td></tr>
</table>

@if ($c['leyendas'])
    <div class="pie">
        @foreach ($c['leyendas'] as $leyenda)
            <div>{{ $leyenda }}</div>
        @endforeach
    </div>
@endif

<div class="pie">Generado el {{ now()->format('d/m/Y H:i') }} · BYT SOLUTION</div>
</body>
</html>
