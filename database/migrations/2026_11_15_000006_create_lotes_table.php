<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('ruc', 11);
            $table->char('periodo', 6);
            $table->string('tipo_libro', 10)->default('rce');
            $table->string('estado', 20)->default('pendiente');
            $table->unsignedInteger('total_items')->default(0);
            $table->unsignedInteger('items_ok')->default(0);
            $table->unsignedInteger('items_error')->default(0);
            $table->string('archivo_path')->nullable();
            $table->string('archivo_nombre')->nullable();
            $table->unsignedBigInteger('archivo_size')->nullable();
            $table->unsignedInteger('creditos_cliente')->default(0);
            $table->unsignedInteger('creditos_jsonpe')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('iniciado_at')->nullable();
            $table->timestamp('finalizado_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lotes');
    }
};