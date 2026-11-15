<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jsonpe_consumos', function (Blueprint $table) {
            $table->id();
            $table->string('funcion', 40);
            $table->unsignedSmallInteger('creditos');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('referencia', 120)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['funcion', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jsonpe_consumos');
    }
};
