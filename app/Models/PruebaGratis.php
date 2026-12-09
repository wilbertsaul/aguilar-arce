<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Documento de facturación (DNI/RUC, como hash) que ya usó la prueba gratuita. */
class PruebaGratis extends Model
{
    protected $table = 'pruebas_gratis';

    protected $fillable = ['documento_hash', 'cuenta_id', 'iniciada_at'];

    protected $casts = ['iniciada_at' => 'datetime'];
}
