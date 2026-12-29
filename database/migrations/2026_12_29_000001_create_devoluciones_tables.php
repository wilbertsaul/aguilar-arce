<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anulación y devolución de ventas del punto de venta. Solo agrega: cada
 * devolución guarda sus líneas, lo que se rebajó del saldo, lo que se
 * reembolsó (y en qué turno de caja) y la nota de crédito que la respalda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devoluciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->foreignId('venta_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('turno_id')->nullable()->constrained('caja_turnos')->nullOnDelete();
            $table->string('tipo', 12);                                   // anulacion | devolucion
            $table->string('motivo', 200);
            $table->decimal('monto', 12, 2);                              // valor de lo devuelto, con IGV
            $table->decimal('a_saldo', 12, 2)->default(0);                // rebajado del saldo de una venta al crédito
            $table->decimal('reembolso', 12, 2)->default(0);              // dinero devuelto al cliente
            $table->string('medio', 15)->nullable();                      // medio del reembolso
            $table->boolean('repone_stock')->default(true);
            $table->foreignId('comprobante_id')->nullable()->constrained('comprobantes')->nullOnDelete(); // nota de crédito
            $table->timestamps();
            $table->index(['empresa_id', 'created_at']);
        });

        Schema::create('devolucion_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('devolucion_id')->constrained('devoluciones')->cascadeOnDelete();
            $table->foreignId('venta_item_id')->constrained('venta_items')->cascadeOnDelete();
            $table->decimal('cantidad', 14, 4);                           // en la unidad vendida (presentación)
            $table->decimal('total', 12, 2);
            $table->timestamps();
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->decimal('devuelto', 12, 2)->default(0)->after('saldo');
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->dropColumn('devuelto');
        });
        Schema::dropIfExists('devolucion_items');
        Schema::dropIfExists('devoluciones');
    }
};
