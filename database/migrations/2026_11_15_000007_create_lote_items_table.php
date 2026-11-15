<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lote_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lote_id')->constrained('lotes')->cascadeOnDelete();
            $table->string('ruc_emisor', 11);
            $table->string('ruc_receptor', 11)->nullable();
            $table->char('tipo_comprobante', 2);
            $table->string('serie', 4);
            $table->string('correlativo', 8);
            $table->date('fecha_emision')->nullable();
            $table->decimal('total', 12, 2)->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->string('origen', 10)->nullable();
            $table->unsignedInteger('creditos_jsonpe')->default(0);
            $table->text('error')->nullable();
            $table->string('hash_cache', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lote_items');
    }
};