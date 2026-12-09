<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComprobanteCuota extends Model
{
    protected $table = 'comprobante_cuotas';

    protected $fillable = ['comprobante_id', 'numero', 'monto', 'fecha_pago'];

    protected $casts = ['monto' => 'float', 'fecha_pago' => 'date'];
}
