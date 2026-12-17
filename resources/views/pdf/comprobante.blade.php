<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $tipoNombre }} {{ $c['numero'] }}</title>
<style>
    @page { margin: 24px 22px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 7px; color: #000; margin: 0; }
    table { border-collapse: collapse; width: 100%; }
    td, th { padding: 0; vertical-align: top; }
    .marco { border: 0.6px solid #000; padding: 6px 7px 6px 7px; }
    .emisor-nombre { font-weight: bold; font-size: 7.5px; padding-top: 14px; }
    .emisor-ubic { padding-top: 16px; }
    .caja { border: 1.4px solid #000; text-align: center; font-weight: bold; font-size: 8px; line-height: 1.75; padding: 2px 4px; }
    .sep { border-bottom: 0.8px solid #000; height: 4px; margin-bottom: 4px; }
    .datos td { padding: 1.5px 0; }
    .datos .etq { width: 26%; }
    .datos .dos { width: 1%; padding-right: 3px; }
    .items { margin-top: 3px; border-bottom: 0.8px solid #000; }
    .items th { font-weight: bold; border-top: 0.8px solid #000; border-bottom: 0.8px solid #000; padding: 2px 3px; text-align: center; }
    .items td { padding: 1.5px 3px; }
    .der { text-align: right; }
    .cen { text-align: center; }
    .resumen { margin-top: 3px; }
    .son { font-weight: bold; padding-top: 3px; }
    .obs { padding-top: 5px; }
    .qr { padding-top: 14px; }
    .totales { border: 0.6px solid #000; padding: 2px 3px; }
    .totales td { padding: 1.3px 0; }
    .totales .t-etq { text-align: right; padding-right: 6px; }
    .totales .t-dos { width: 8px; }
    .totales .t-val { border: 0.6px solid #000; text-align: right; padding: 1px 3px; width: 70px; }
    .leyenda { border: 0.6px solid #000; font-style: italic; padding: 2px 3px; margin-top: 3px; }
    .marca-agua { position: fixed; top: 190px; left: -40px; width: 680px; text-align: center; transform: rotate(-35deg);
        font-size: 44px; font-weight: bold; color: #c62828; opacity: 0.18; line-height: 1.2; }
    .aviso-prueba { border: 1px solid #c62828; color: #c62828; font-weight: bold; text-align: center; padding: 3px; margin-top: 4px; font-size: 7.5px; }
</style>
</head>
<body>
@if ($prueba ?? false)
    <div class="marca-agua">SIN VALIDEZ<br>AMBIENTE DE PRUEBAS SUNAT</div>
@endif
@php
    $m = fn ($n) => $simbolo.' '.number_format((float) $n, 2, '.', ',');
    $n2 = fn ($n) => number_format((float) $n, 2, '.', ',');
    // Valor unitario tal como viene en el XML (SUNAT no lo redondea), mínimo 2 decimales.
    $vu = fn ($n) => round((float) $n, 2) == (float) $n ? $n2($n) : rtrim(number_format((float) $n, 10, '.', ''), '0');
    $cant = fn ($n) => rtrim(rtrim(number_format((float) $n, 4, '.', ','), '0'), '.');
    $t = $c['totales'];
    $esNota = in_array($c['tipo'], ['07', '08'], true);
@endphp

<div class="marco">
    <table>
        <tr>
            <td style="width:58%">
                @if ($logo ?? null)<img src="{{ $logo }}" alt="" style="max-width: 150px; max-height: 48px; margin-top: 2px">@endif
                <div class="emisor-nombre"@if ($logo ?? null) style="padding-top: 5px"@endif>{{ $c['emisor']['razon_social'] ?? $c['emisor']['nombre_comercial'] }}</div>
                @if ($c['emisor']['direccion'])<div style="padding-top:4px">{{ $c['emisor']['direccion'] }}</div>@endif
                <div class="emisor-ubic">{{ $c['emisor']['ubicacion'] }}</div>
            </td>
            <td style="width:42%">
                <div class="caja">
                    {{ mb_strtoupper($tipoNombre) }}<br>
                    RUC: {{ $c['emisor']['ruc'] }}<br>
                    {{ $c['numero'] }}
                </div>
            </td>
        </tr>
    </table>
    <div class="sep"></div>

    <table class="datos">
        @if ($c['fecha_vencimiento'])
            <tr><td class="etq">Fecha de Vencimiento</td><td class="dos">:</td><td style="width:43%">{{ $c['fecha_vencimiento'] }}</td>
                <td>@if ($c['forma_pago'])Forma de pago : {{ $c['forma_pago'] }}@endif</td></tr>
        @endif
        <tr><td class="etq">Fecha de Emisión</td><td class="dos">:</td><td style="width:43%">{{ $c['fecha_emision'] }}{{ $c['hora_emision'] ? ' '.$c['hora_emision'] : '' }}</td>
            <td>@if (! $c['fecha_vencimiento'] && $c['forma_pago'])Forma de pago : {{ $c['forma_pago'] }}@endif</td></tr>
        <tr><td class="etq">Señor(es)</td><td class="dos">:</td><td colspan="2">{{ $c['receptor']['nombre'] ?? '-' }}</td></tr>
        <tr><td class="etq">{{ $documento }}</td><td class="dos">:</td><td colspan="2">{{ $c['receptor']['numero_doc'] ?? '-' }}</td></tr>
        <tr><td class="etq">Dirección del Cliente</td><td class="dos">:</td><td colspan="2">{{ $c['receptor']['direccion'] }}</td></tr>
        <tr><td class="etq">Tipo de Moneda</td><td class="dos">:</td><td colspan="2">{{ $monedaNombre }}</td></tr>
        @if ($esNota && $c['documento_referencia'])
            <tr><td class="etq">Documento que modifica</td><td class="dos">:</td><td colspan="2">{{ $c['documento_referencia'] }}</td></tr>
        @endif
        @if ($esNota && $c['motivo'])
            <tr><td class="etq">Motivo o Sustento</td><td class="dos">:</td><td colspan="2">{{ $c['motivo'] }}</td></tr>
        @endif
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width:8%">Cantidad</th>
                <th style="width:10%">Unidad Medida</th>
                <th style="width:9%; text-align:left">Código</th>
                <th>Descripción</th>
                <th style="width:12%">Valor Unitario</th>
                <th style="width:9%">ICBPER</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($c['items'] as $item)
                <tr>
                    <td class="der">{{ $cant($item['cantidad']) }}</td>
                    <td class="cen">{{ $unidades[$item['unidad'] ?? ''] ?? $item['unidad'] }}</td>
                    <td>{{ $item['codigo'] }}</td>
                    <td>{{ $item['descripcion'] }}</td>
                    <td class="der">{{ $vu($item['valor_unitario']) }}</td>
                    <td class="der">{{ $n2($item['icbper']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6">El XML no contiene líneas de detalle.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="resumen">
        <tr>
            <td style="width:64%; padding-right:8px">
                <div class="son">SON: {{ $son }}</div>
                @if ($c['textos'])
                    <div class="obs">
                        @foreach ($c['textos'] as $texto)
                            <strong>{{ $texto['nombre'] }}:</strong>{{ $texto['valor'] }}
                        @endforeach
                    </div>
                @elseif ($c['leyendas'])
                    <div class="obs"><strong>Observación:</strong> {{ implode(' / ', $c['leyendas']) }}</div>
                @endif
                @if ($qr)
                    <div class="qr"><img src="{{ $qr }}" style="width:70px; height:70px"></div>
                @endif
            </td>
            <td style="width:36%">
                <div class="totales">
                    <table>
                        @foreach ([
                            'Descuento Global' => $t['descuento_global'],
                            'Total valor venta gravado' => $t['gravado'],
                            'Total valor venta inafecto' => $t['inafecto'],
                            'Total valor venta exonerado' => $t['exonerado'],
                            'Total valor venta gratuito' => $t['gratuito'],
                            'Total valor venta exportación' => $t['exportacion'],
                            'Descuento Global **' => $t['descuento_global'],
                            'Total descuentos' => $t['descuentos'],
                            'Sumatoria otros tributos' => $t['otros_tributos'],
                            'Sumatoria otros cargos' => $t['otros_cargos'],
                            'Sumatoria ISC' => $t['isc'],
                            'Sumatoria IGV' => $t['igv'],
                            'Sumatoria ICBPER' => $t['icbper'],
                            'Monto total del anticipo' => $t['anticipos'],
                            'Importe total' => $c['total'],
                        ] as $etiqueta => $valor)
                            <tr>
                                <td class="t-etq">{{ $etiqueta }}</td>
                                <td class="t-dos">:</td>
                                <td class="t-val">{{ $m($valor) }}</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <div class="leyenda">{{ $leyenda }}</div>
    @if ($prueba ?? false)
        <div class="aviso-prueba">COMPROBANTE DE PRUEBA EMITIDO EN EL AMBIENTE BETA DE SUNAT: NO TIENE VALIDEZ TRIBUTARIA NI ESTÁ REGISTRADO EN SUNAT.</div>
    @endif
</div>
</body>
</html>
