<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Ingreso de mercadería al almacén: manual o desde una compra descargada de SUNAT. */
class Ingreso extends Model
{
    protected $table = 'ingresos';

    protected $fillable = ['empresa_id', 'user_id', 'proveedor_id', 'lote_item_id', 'documento', 'fecha', 'total', 'observacion'];

    protected $casts = ['fecha' => 'date', 'total' => 'float'];

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(IngresoItem::class);
    }
}
