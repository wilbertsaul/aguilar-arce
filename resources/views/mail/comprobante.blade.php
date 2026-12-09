<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $c->tipoNombre() }} {{ $c->numeroCompleto() }}</title></head>
<body style="margin:0;padding:24px;background:#f3f6fb;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #dfe5ef;border-radius:12px;">
    <tr><td style="padding:24px 28px;border-bottom:1px solid #dfe5ef;">
        <p style="margin:0;font-size:18px;font-weight:bold;color:#163a73;">{{ $e->nombre_comercial ?: $e->razon_social }}</p>
        <p style="margin:4px 0 0;font-size:12px;color:#6b7280;">RUC {{ $e->ruc }}</p>
    </td></tr>
    <tr><td style="padding:24px 28px;font-size:14px;line-height:1.6;">
        @if ($c->ambiente === 'beta')
            <p style="margin:0 0 16px;padding:10px 12px;background:#fff7ed;border:1px solid #fed7aa;border-radius:8px;color:#9a3412;font-size:13px;">
                Este es un comprobante de <strong>prueba</strong>, sin validez tributaria.</p>
        @endif
        <p style="margin:0 0 12px;">Hola {{ $c->cli_nombre }},</p>
        <p style="margin:0 0 16px;">Te enviamos tu {{ mb_strtolower($c->tipoNombre()) }} electrónica:</p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f6fb;border-radius:8px;font-size:14px;">
            <tr><td style="padding:10px 14px;color:#6b7280;">Comprobante</td><td style="padding:10px 14px;text-align:right;font-weight:bold;color:#163a73;">{{ $c->numeroCompleto() }}</td></tr>
            <tr><td style="padding:0 14px 10px;color:#6b7280;">Fecha de emisión</td><td style="padding:0 14px 10px;text-align:right;">{{ $c->fecha_emision->format('d/m/Y') }}</td></tr>
            <tr><td style="padding:0 14px 10px;color:#6b7280;">Total</td><td style="padding:0 14px 10px;text-align:right;font-weight:bold;">{{ $c->simboloMoneda() }} {{ number_format($c->total, 2) }}</td></tr>
        </table>
        <p style="margin:16px 0 0;">Adjuntamos el PDF, el XML firmado{{ $c->cdr_path ? ' y la constancia de recepción de SUNAT (CDR)' : '' }}.</p>
        @if ($e->email)<p style="margin:16px 0 0;color:#6b7280;font-size:13px;">Si tienes alguna consulta, responde este correo.</p>@endif
    </td></tr>
    <tr><td style="padding:16px 28px;border-top:1px solid #dfe5ef;font-size:11px;color:#9ca3af;">
        Comprobante electrónico emitido con BYT SOLUTION.
    </td></tr>
</table>
</body>
</html>
