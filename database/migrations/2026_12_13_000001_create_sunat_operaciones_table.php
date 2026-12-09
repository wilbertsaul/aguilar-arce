<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anulaciones ante SUNAT: comunicación de baja (RA) para facturas y sus notas,
 * y resumen diario con estado "3" (RC) para boletas y sus notas. Ambas son
 * asíncronas: SUNAT devuelve un ticket que luego se consulta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sunat_operaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('comprobante_id')->constrained('comprobantes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tipo', 2); // RA | RC
            $table->string('referencia', 32); // RA-20261213-1
            $table->string('ambiente', 12);
            $table->date('fecha_referencia'); // emisión del comprobante anulado
            $table->date('fecha_envio');
            $table->string('motivo', 100)->nullable();
            // pendiente | enviado (ticket en proceso) | aceptado | observado | rechazado | error
            $table->string('estado', 12)->default('pendiente');
            $table->string('ticket', 50)->nullable();
            $table->string('sunat_codigo', 10)->nullable();
            $table->string('sunat_descripcion', 2000)->nullable();
            $table->string('xml_path')->nullable();
            $table->string('cdr_path')->nullable();
            $table->unsignedSmallInteger('consultas')->default(0);
            $table->timestamp('resuelto_at')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'ambiente', 'referencia']);
            $table->index(['estado', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sunat_operaciones');
    }
};
