<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suscripciones', function (Blueprint $table) {
            // Solo planes de facturación; los de descargas siguen ligados al usuario.
            $table->foreignId('cuenta_id')->nullable()->after('user_id')->constrained('cuentas')->nullOnDelete();
        });

        Schema::table('pedidos', function (Blueprint $table) {
            $table->foreignId('cuenta_id')->nullable()->after('user_id')->constrained('cuentas')->nullOnDelete();
            // pendiente | procesando | pagado | fallido | reembolsado
            $table->string('estado', 20)->default('pendiente')->change();
            // Comprobante de BYT SOLUTION por este cobro (se emite en una fase posterior).
            $table->string('comprobante_estado', 20)->default('no_aplica')->after('notas');
            $table->unsignedBigInteger('comprobante_id')->nullable()->after('comprobante_estado');
        });

        Schema::create('suscripcion_cupos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('suscripcion_id')->constrained('suscripciones')->cascadeOnDelete();
            $table->string('recurso', 20); // comprobantes | consultas_doc | compras
            $table->char('periodo', 7);     // YYYY-MM
            $table->unsignedInteger('incluido');
            $table->unsignedInteger('usado')->default(0);
            $table->timestamps();
            $table->unique(['suscripcion_id', 'recurso', 'periodo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suscripcion_cupos');

        Schema::table('pedidos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cuenta_id');
            $table->dropColumn(['comprobante_estado', 'comprobante_id']);
        });

        Schema::table('suscripciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cuenta_id');
        });
    }
};
