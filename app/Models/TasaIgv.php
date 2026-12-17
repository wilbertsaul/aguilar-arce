<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Tasa total de IGV (IGV + IPM) de un régimen desde una fecha. La edita solo el admin de BYT. */
class TasaIgv extends Model
{
    protected $table = 'tasas_igv';

    public const GENERAL = 'general';

    public const REGIMENES = [
        self::GENERAL => 'General',
        'mype_turismo' => 'Especial: hoteles y restaurantes MYPE',
    ];

    protected $fillable = ['regimen', 'desde', 'tasa', 'nota'];

    protected $casts = ['desde' => 'date', 'tasa' => 'float'];

    /** Tasa del régimen vigente en la fecha; null si el régimen no tiene ninguna cargada. */
    public static function vigente(string $regimen, ?CarbonInterface $fecha = null): ?float
    {
        $tasa = self::where('regimen', $regimen)
            ->whereDate('desde', '<=', ($fecha ?? today())->toDateString())
            ->orderByDesc('desde')->value('tasa');

        return $tasa === null ? null : (float) $tasa;
    }

    /** Regímenes que una empresa puede elegir hoy: solo los que ya tienen una tasa vigente. */
    public static function disponibles(): array
    {
        return array_filter(self::REGIMENES, fn ($r) => $r === self::GENERAL || self::vigente($r) !== null, ARRAY_FILTER_USE_KEY);
    }
}
