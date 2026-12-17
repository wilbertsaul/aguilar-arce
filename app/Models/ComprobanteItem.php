<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComprobanteItem extends Model
{
    protected $table = 'comprobante_items';

    /** Catálogo 03 (las más usadas). */
    public const UNIDADES = ['NIU' => 'Unidad', 'ZZ' => 'Servicio', 'KGM' => 'Kilogramo', 'LTR' => 'Litro', 'MTR' => 'Metro', 'BX' => 'Caja', 'HUR' => 'Hora',
        'GLL' => 'Galón', 'MTK' => 'Metro cuadrado', 'PK' => 'Paquete', 'DZN' => 'Docena'];

    /** Catálogo 07 (operaciones onerosas). */
    public const AFECTACIONES = ['10' => 'Gravado', '20' => 'Exonerado', '30' => 'Inafecto'];

    protected $fillable = [
        'comprobante_id', 'orden', 'codigo', 'descripcion', 'unidad', 'cantidad', 'precio_unitario',
        'valor_unitario', 'afectacion', 'tasa_igv', 'base', 'igv', 'total',
    ];

    protected $casts = [
        'cantidad' => 'float', 'precio_unitario' => 'float', 'valor_unitario' => 'float',
        'tasa_igv' => 'float', 'base' => 'float', 'igv' => 'float', 'total' => 'float',
    ];
}
