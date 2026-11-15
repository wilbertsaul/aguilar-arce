<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComprobanteCache extends Model
{
    protected $table = 'comprobantes_cache';

    protected $fillable = [
        'hash', 'ruc_emisor', 'tipo_comprobante', 'serie', 'correlativo',
        'xml_path', 'cdr_path', 'pdf_path', 'xml_nombre', 'cdr_nombre', 'hits', 'expira_at',
    ];

    protected $casts = [
        'expira_at' => 'datetime',
        'hits' => 'integer',
    ];

    public function vigente(): bool
    {
        return $this->expira_at && $this->expira_at->isFuture();
    }
}
