<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Listas públicas de SUNAT de sujetos sin capacidad operativa (SSCO). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ssco_sujetos', function (Blueprint $table) {
            $table->id();
            $table->char('ruc', 11);
            $table->string('lista', 10);                     // ssco | relacion
            $table->string('razon_social', 250);
            $table->string('resolucion', 250)->nullable();
            $table->date('fecha_firme')->nullable();
            $table->date('fecha_publicacion')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamp('confirmado_at')->nullable();   // última importación que lo trajo
            $table->timestamp('retirado_at')->nullable();     // cuándo se detectó que salió de la lista
            $table->timestamps();

            $table->unique(['ruc', 'lista']);
            $table->index(['activo', 'ruc']);
        });

        Schema::create('ssco_importaciones', function (Blueprint $table) {
            $table->id();
            $table->string('lista', 10);
            $table->string('resultado', 12);                  // ok | sin_cambios | rechazado | error
            $table->timestamp('archivo_fecha')->nullable();   // Last-Modified del archivo de SUNAT
            $table->unsignedInteger('filas')->default(0);
            $table->unsignedInteger('sujetos')->default(0);
            $table->unsignedInteger('retirados')->default(0);
            $table->string('mensaje', 500)->nullable();
            $table->timestamps();

            $table->index(['lista', 'resultado', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ssco_importaciones');
        Schema::dropIfExists('ssco_sujetos');
    }
};
