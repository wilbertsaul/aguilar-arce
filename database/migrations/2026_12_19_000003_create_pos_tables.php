<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Punto de venta (fase 3): caja, ventas, pagos y stock con kardex.
 * Solo agrega: los productos existentes quedan sin control de stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', function (Blueprint $table) {
            $table->boolean('vende_sin_stock')->default(false)->after('ticket_pie');
            $table->boolean('nota_interna')->default(false)->after('vende_sin_stock');
            $table->decimal('descuento_max', 5, 2)->default(10)->after('nota_interna'); // % máximo para operadores
        });

        Schema::create('categorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->string('nombre', 60);
            $table->timestamps();
            $table->unique(['empresa_id', 'nombre']);
        });

        Schema::table('productos', function (Blueprint $table) {
            $table->string('tipo', 10)->default('producto')->after('empresa_id');       // producto | servicio
            $table->string('codigo_barras', 30)->nullable()->after('codigo');
            $table->foreignId('categoria_id')->nullable()->after('codigo_barras')->constrained('categorias')->nullOnDelete();
            $table->string('marca', 60)->nullable()->after('categoria_id');
            $table->decimal('costo', 14, 4)->default(0)->after('precio');
            $table->boolean('controla_stock')->default(false)->after('costo');
            $table->decimal('stock', 14, 4)->default(0)->after('controla_stock');
            $table->decimal('stock_minimo', 14, 4)->default(0)->after('stock');
            $table->boolean('boton_rapido')->default(false)->after('stock_minimo');      // botón en el POS (pan, verduras)
            $table->unique(['empresa_id', 'codigo_barras']);
        });

        Schema::create('cajas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->string('nombre', 40);
            $table->boolean('activa')->default(true);
            $table->timestamps();
            $table->unique(['empresa_id', 'nombre']);
        });

        Schema::create('caja_turnos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->foreignId('caja_id')->constrained('cajas')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // Igual a caja_id mientras está abierto y null al cerrarlo: la base impide dos turnos abiertos en una caja.
            $table->unsignedBigInteger('abierta_caja_id')->nullable()->unique();
            $table->decimal('monto_inicial', 12, 2)->default(0);
            $table->timestamp('abierto_at');
            $table->timestamp('cerrado_at')->nullable();
            $table->foreignId('cerrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->json('esperado')->nullable();   // por medio de pago, al cerrar
            $table->json('contado')->nullable();
            $table->decimal('diferencia', 12, 2)->nullable();
            $table->string('observacion', 500)->nullable();
            $table->timestamps();
            $table->index(['empresa_id', 'abierto_at']);
        });

        Schema::create('ventas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('turno_id')->nullable()->constrained('caja_turnos')->nullOnDelete();
            $table->unsignedInteger('numero');                       // número interno por empresa
            $table->string('clave', 64);                             // clave del intento: evita ventas dobles
            $table->string('documento', 2);                          // 03 boleta | 01 factura | NV nota de venta interna
            $table->string('origen', 15)->default('pos');
            $table->string('estado', 20)->default('cobrada');        // cobrada | anulada
            $table->string('cli_tipo_doc', 1)->default('0');
            $table->string('cli_num_doc', 15)->default('-');
            $table->string('cli_nombre', 250)->default('CLIENTES VARIOS');
            $table->decimal('subtotal', 12, 2);                      // antes de descuentos
            $table->decimal('descuento', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->decimal('pagado', 12, 2);
            $table->decimal('vuelto', 12, 2)->default(0);
            $table->foreignId('comprobante_id')->nullable()->constrained('comprobantes')->nullOnDelete();
            $table->timestamps();
            $table->unique(['empresa_id', 'clave']);
            $table->unique(['empresa_id', 'numero']);
            $table->index(['empresa_id', 'created_at']);
        });

        Schema::create('venta_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained()->cascadeOnDelete();
            $table->foreignId('producto_id')->nullable()->constrained()->nullOnDelete();
            $table->string('codigo', 30)->nullable();
            $table->string('descripcion', 500);
            $table->string('unidad', 3);
            $table->decimal('cantidad', 14, 4);
            $table->decimal('precio_lista', 14, 4);                  // precio del catálogo, con IGV
            $table->decimal('descuento', 12, 2)->default(0);         // de la línea más su parte del descuento total
            $table->decimal('precio_unitario', 18, 6);               // el que va al comprobante, ya rebajado
            $table->decimal('total', 12, 2);
            $table->string('afectacion', 2);
            $table->decimal('costo', 14, 4)->default(0);             // costo del momento, para el margen
            $table->timestamps();
        });

        Schema::create('venta_pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained()->cascadeOnDelete();
            $table->foreignId('turno_id')->nullable()->constrained('caja_turnos')->nullOnDelete();
            $table->string('medio', 15);                             // efectivo | yape | plin | tarjeta | transferencia
            $table->decimal('monto', 12, 2);                         // lo que queda en caja (el vuelto ya descontado)
            $table->string('operacion', 40)->nullable();
            $table->timestamps();
            $table->index(['turno_id', 'medio']);
        });

        Schema::create('caja_movimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->foreignId('turno_id')->constrained('caja_turnos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('tipo', 10);                              // ingreso | egreso
            $table->decimal('monto', 12, 2);
            $table->string('motivo', 200);
            $table->timestamps();
        });

        Schema::create('stock_movimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tipo', 12);                              // inicial | compra | venta | devolucion | ajuste | merma | anulacion
            $table->decimal('cantidad', 14, 4);                      // con signo, en la unidad base
            $table->decimal('saldo', 14, 4);
            $table->decimal('costo', 14, 4)->default(0);
            $table->string('origen', 30)->nullable();                // p. ej. venta_item:15
            $table->string('nota', 200)->nullable();
            $table->timestamps();
            $table->unique(['producto_id', 'tipo', 'origen']);       // nunca se descuenta dos veces lo mismo
            $table->index(['empresa_id', 'producto_id', 'id']);
        });

        Schema::table('comprobantes', function (Blueprint $table) {
            $table->foreignId('venta_id')->nullable()->after('empresa_id')->constrained('ventas')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('comprobantes', fn (Blueprint $t) => $t->dropConstrainedForeignId('venta_id'));
        Schema::dropIfExists('stock_movimientos');
        Schema::dropIfExists('caja_movimientos');
        Schema::dropIfExists('venta_pagos');
        Schema::dropIfExists('venta_items');
        Schema::dropIfExists('ventas');
        Schema::dropIfExists('caja_turnos');
        Schema::dropIfExists('cajas');
        Schema::table('productos', function (Blueprint $table) {
            $table->dropUnique(['empresa_id', 'codigo_barras']);
            $table->dropConstrainedForeignId('categoria_id');
            $table->dropColumn(['tipo', 'codigo_barras', 'marca', 'costo', 'controla_stock', 'stock', 'stock_minimo', 'boton_rapido']);
        });
        Schema::dropIfExists('categorias');
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn(['vende_sin_stock', 'nota_interna', 'descuento_max']));
    }
};
