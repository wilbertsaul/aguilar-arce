<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Catálogo de productos y servicios de cada empresa, para elegirlos al emitir. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('codigo', 30)->nullable();
            $table->string('descripcion', 500);
            $table->string('unidad', 3)->default('NIU');   // catálogo 03
            $table->char('moneda', 3)->default('PEN');
            $table->decimal('precio', 14, 4);                // precio unitario con IGV
            $table->char('afectacion', 2)->default('10');   // 10 gravado, 20 exonerado, 30 inafecto
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['empresa_id', 'codigo']);
            $table->index(['empresa_id', 'activo', 'descripcion']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('productos');
    }
};
