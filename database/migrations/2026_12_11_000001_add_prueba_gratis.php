<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prueba gratuita del sistema de facturación: un plan con periodicidad
 * "prueba" (15 días, solo beta) y el registro de los documentos que ya la usaron.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Los enum solo admitían mensual/anual.
        Schema::table('planes', function (Blueprint $table) {
            $table->string('periodicidad', 20)->default('mensual')->change();
        });

        Schema::table('suscripciones', function (Blueprint $table) {
            $table->string('periodo', 20)->default('mensual')->change();
        });

        Schema::table('cuentas', function (Blueprint $table) {
            // Se registró eligiendo la prueba: se activa al verificar el correo.
            $table->boolean('prueba_solicitada')->default(false)->after('estado');
        });

        // Una prueba por DNI/RUC de facturación; sobrevive aunque se borre la cuenta.
        Schema::create('pruebas_gratis', function (Blueprint $table) {
            $table->id();
            $table->char('documento_hash', 64)->unique();
            $table->foreignId('cuenta_id')->nullable()->constrained('cuentas')->nullOnDelete();
            $table->timestamp('iniciada_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pruebas_gratis');

        Schema::table('cuentas', function (Blueprint $table) {
            $table->dropColumn('prueba_solicitada');
        });

        Schema::table('suscripciones', function (Blueprint $table) {
            $table->enum('periodo', ['mensual', 'anual'])->default('mensual')->change();
        });

        Schema::table('planes', function (Blueprint $table) {
            $table->enum('periodicidad', ['mensual', 'anual'])->default('mensual')->change();
        });
    }
};
