<?php

namespace App\Support;

/**
 * Convierte importes a letras en el formato de los comprobantes peruanos:
 * 60.00 PEN -> "SESENTA Y 00/100 SOLES".
 */
class NumeroALetras
{
    private const UNIDADES = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE',
        'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE',
        'VEINTE', 'VEINTIUNO', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE'];

    private const DECENAS = ['', '', '', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];

    private const CENTENAS = ['', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS',
        'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS'];

    public const MONEDAS = [
        'PEN' => 'SOLES',
        'USD' => 'DÓLARES AMERICANOS',
        'EUR' => 'EUROS',
    ];

    public static function importe(float $monto, string $moneda = 'PEN'): string
    {
        $centimos = (int) round(abs($monto) * 100);
        $entero = intdiv($centimos, 100);
        $decimales = str_pad((string) ($centimos % 100), 2, '0', STR_PAD_LEFT);

        return trim(self::entero($entero)." Y {$decimales}/100 ".(self::MONEDAS[strtoupper($moneda)] ?? strtoupper($moneda)));
    }

    public static function entero(int $n): string
    {
        if ($n === 0) {
            return 'CERO';
        }

        $partes = [];

        $millones = intdiv($n, 1_000_000);
        $resto = $n % 1_000_000;
        if ($millones > 0) {
            $partes[] = $millones === 1 ? 'UN MILLÓN' : self::apocopar(self::hastaMil($millones)).' MILLONES';
        }

        $miles = intdiv($resto, 1000);
        $resto %= 1000;
        if ($miles > 0) {
            $partes[] = $miles === 1 ? 'MIL' : self::apocopar(self::hastaMil($miles)).' MIL';
        }

        if ($resto > 0) {
            $partes[] = self::hastaMil($resto);
        }

        return implode(' ', $partes);
    }

    private static function hastaMil(int $n): string
    {
        if ($n === 100) {
            return 'CIEN';
        }

        $c = intdiv($n, 100);
        $d = $n % 100;
        $texto = self::CENTENAS[$c];

        if ($d > 0) {
            $texto .= ($texto ? ' ' : '').($d < 30
                ? self::UNIDADES[$d]
                : self::DECENAS[intdiv($d, 10)].($d % 10 ? ' Y '.self::UNIDADES[$d % 10] : ''));
        }

        return $texto;
    }

    /** "VEINTIUNO MIL" -> "VEINTIÚN MIL", "UNO" -> "UN". */
    private static function apocopar(string $texto): string
    {
        return preg_replace(['/VEINTIUNO$/u', '/UNO$/u'], ['VEINTIÚN', 'UN'], $texto);
    }
}
