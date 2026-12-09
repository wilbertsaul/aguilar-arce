<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cuenta = cliente que paga el plan de facturación (unidad de aislamiento).
        Schema::create('cuentas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->string('nombre');
            // Datos para el comprobante de BYT SOLUTION por el cobro del plan.
            $table->char('fact_tipo_doc', 1); // 1 = DNI (boleta), 6 = RUC (factura)
            $table->string('fact_num_doc', 11);
            $table->string('fact_nombre');
            $table->string('fact_direccion')->nullable();
            $table->string('estado', 20)->default('pendiente_pago'); // pendiente_pago | activa | suspendida
            $table->timestamps();
        });

        Schema::create('cuenta_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cuenta_id')->constrained('cuentas')->cascadeOnDelete();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('rol', 20)->default('dueno'); // dueno | emisor | lectura
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cuenta_user');
        Schema::dropIfExists('cuentas');
    }
};
