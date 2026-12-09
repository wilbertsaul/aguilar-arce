<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Invitaciones del dueño para sumar usuarios a su cuenta (Equipo). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cuenta_id')->constrained('cuentas')->cascadeOnDelete();
            $table->string('email', 150);
            $table->string('rol', 12); // emisor | lectura
            // Solo el hash: el enlace del correo es la única copia del token.
            $table->char('token_hash', 64)->unique();
            $table->foreignId('invitado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expira_at');
            $table->timestamp('aceptada_at')->nullable();
            $table->timestamps();

            $table->index(['cuenta_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitaciones');
    }
};
