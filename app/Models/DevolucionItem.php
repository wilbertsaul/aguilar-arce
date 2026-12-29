<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DevolucionItem extends Model
{
    protected $table = 'devolucion_items';

    protected $fillable = ['devolucion_id', 'venta_item_id', 'cantidad', 'total'];

    protected $casts = ['cantidad' => 'float', 'total' => 'float'];

    public function ventaItem(): BelongsTo
    {
        return $this->belongsTo(VentaItem::class);
    }
}
