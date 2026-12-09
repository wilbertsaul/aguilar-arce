<?php

namespace App\Services\Facturacion;

use App\Models\Empresa;
use App\Models\Serie;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Series y correlativos por empresa (portado de IziPay: SeriesService).
 */
class SerieService
{
    /** Series por defecto; el cliente las puede cambiar si ya usa otras. */
    public const POR_DEFECTO = [
        'beta' => ['01' => 'FP01', '03' => 'BP01', '07' => ['FC01', 'BC01']],
        'produccion' => ['01' => 'F001', '03' => 'B001', '07' => ['FC02', 'BC02']],
    ];

    public function crearPorDefecto(Empresa $empresa): void
    {
        foreach (self::POR_DEFECTO as $ambiente => $tipos) {
            foreach ($tipos as $tipo => $series) {
                foreach ((array) $series as $serie) {
                    Serie::firstOrCreate(
                        ['empresa_id' => $empresa->id, 'serie' => $serie],
                        ['tipo_doc' => $tipo, 'ambiente' => $ambiente, 'siguiente' => 1, 'activa' => true],
                    );
                }
            }
        }
    }

    /**
     * Valida el formato SUNAT de la serie según el tipo:
     * factura F + 3, boleta B + 3, nota de crédito F/B + 3 (alfanumérico).
     */
    public static function validar(string $tipoDoc, string $serie): ?string
    {
        $serie = strtoupper($serie);

        $ok = match ($tipoDoc) {
            '01' => preg_match('/^F[A-Z0-9]{3}$/', $serie) === 1,
            '03' => preg_match('/^B[A-Z0-9]{3}$/', $serie) === 1,
            '07' => preg_match('/^[FB][A-Z0-9]{3}$/', $serie) === 1,
            default => false,
        };

        return $ok ? null : match ($tipoDoc) {
            '01' => 'La serie de factura debe empezar con F y tener 4 caracteres (ej. F001).',
            '03' => 'La serie de boleta debe empezar con B y tener 4 caracteres (ej. B001).',
            default => 'La serie de nota de crédito debe empezar con F o B y tener 4 caracteres (ej. FC01).',
        };
    }

    /**
     * Reserva el siguiente correlativo de forma atómica: dos emisiones
     * simultáneas nunca obtienen el mismo número.
     */
    public function siguiente(Empresa $empresa, string $serie): int
    {
        return (int) DB::transaction(function () use ($empresa, $serie): int {
            $fila = Serie::where('empresa_id', $empresa->id)
                ->where('serie', $serie)
                ->where('ambiente', $empresa->ambiente())
                ->where('activa', true)
                ->lockForUpdate()
                ->first();

            if (! $fila) {
                throw new RuntimeException("La serie {$serie} no está activa para el ambiente {$empresa->ambiente()}.");
            }

            $numero = $fila->siguiente;
            $fila->update(['siguiente' => $numero + 1]);

            return $numero;
        }, 5);
    }
}
