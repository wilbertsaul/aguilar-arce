<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JsonpeConsumo extends Model
{
    protected $table = 'jsonpe_consumos';

    public $timestamps = false;

    protected $fillable = [
        'funcion', 'creditos', 'user_id', 'referencia', 'meta',
    ];

    protected $casts = [
        'meta' => 'array',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
