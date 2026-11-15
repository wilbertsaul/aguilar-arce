<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sire_credenciales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('ruc', 11);
            $table->string('sol_usuario', 50);
            $table->text('sol_clave');
            $table->text('client_id');
            $table->text('client_secret');
            $table->timestamp('verificado_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'ruc']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sire_credenciales');
    }
};