<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4 (ferretería y almacén): presentaciones, precio por mayor,
 * cotizaciones, venta al crédito con abonos e ingresos a almacén.
 * Solo agrega tablas y columnas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->string('modelo', 60)->nullable()->after('marca');
            $table->string('medida', 40)->nullable()->after('modelo');
            $table->string('ubicacion', 40)->nullable()->after('medida');   // pasillo o estante en el almacén
        });

        Schema::create('producto_presentaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained()->cascadeOnDelete();
            $table->string('nombre', 40);                         // p. ej. "Caja x 100"
            $table->string('unidad', 3)->default('BX');
            $table->decimal('factor', 14, 4);                     // unidades base que contiene
            $table->string('codigo_barras', 30)->nullable();
            $table->decimal('precio', 14, 4);                     // con IGV
            $table->boolean('activa')->default(true);
            $table->timestamps();
            $table->unique(['empresa_id', 'codigo_barras']);
            $table->unique(['producto_id', 'nombre']);
        });

        Schema::create('producto_precios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained()->cascadeOnDelete();
            $table->decimal('desde', 14, 4);                      // desde esta cantidad (unidad base)
            $table->decimal('precio', 14, 4);                     // con IGV
            $table->timestamps();
            $table->unique(['producto_id', 'desde']);
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->string('forma_pago', 10)->default('contado')->after('documento');
            $table->decimal('saldo', 12, 2)->default(0)->after('vuelto');     // pendiente de una venta al crédito
            $table->foreignId('cotizacion_id')->nullable()->after('comprobante_id');
        });

        Schema::table('venta_items', function (Blueprint $table) {
            $table->foreignId('presentacion_id')->nullable()->after('producto_id')->constrained('producto_presentaciones')->nullOnDelete();
            $table->decimal('factor', 14, 4)->default(1)->after('presentacion_id');
        });

        Schema::create('cotizaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('numero');
            $table->string('cli_tipo_doc', 1)->default('0');
            $table->string('cli_num_doc', 15)->default('-');
            $table->string('cli_nombre', 250)->default('CLIENTES VARIOS');
            $table->string('cli_telefono', 20)->nullable();
            $table->date('vence');
            $table->string('estado', 12)->default('vigente');     // vigente | convertida | anulada
            $table->decimal('subtotal', 12, 2);
            $table->decimal('descuento', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->string('observacion', 500)->nullable();
            $table->foreignId('venta_id')->nullable()->constrained('ventas')->nullOnDelete();
            $table->timestamps();
            $table->unique(['empresa_id', 'numero']);
            $table->index(['empresa_id', 'estado']);
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->foreign('cotizacion_id')->references('id')->on('cotizaciones')->nullOnDelete();
        });

        Schema::create('cotizacion_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cotizacion_id')->constrained('cotizaciones')->cascadeOnDelete();
            $table->foreignId('producto_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('presentacion_id')->nullable()->constrained('producto_presentaciones')->nullOnDelete();
            $table->string('descripcion', 500);
            $table->string('unidad', 3);
            $table->decimal('cantidad', 14, 4);
            $table->decimal('precio_lista', 14, 4);
            $table->decimal('descuento', 12, 2)->default(0);
            $table->decimal('precio_unitario', 18, 6);           // precio cotizado, ya rebajado
            $table->decimal('total', 12, 2);
            $table->timestamps();
        });

        Schema::create('abonos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->foreignId('venta_id')->constrained()->cascadeOnDelete();
            $table->foreignId('turno_id')->nullable()->constrained('caja_turnos')->nullOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('medio', 15);
            $table->decimal('monto', 12, 2);
            $table->string('operacion', 40)->nullable();
            $table->timestamps();
            $table->index(['turno_id', 'medio']);
        });

        Schema::create('proveedores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->char('ruc', 11);
            $table->string('razon_social', 250);
            $table->timestamps();
            $table->unique(['empresa_id', 'ruc']);
        });

        Schema::create('proveedor_productos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('proveedores')->cascadeOnDelete();
            $table->string('codigo', 60);                         // código o descripción del proveedor
            $table->foreignId('producto_id')->constrained()->cascadeOnDelete();
            $table->foreignId('presentacion_id')->nullable()->constrained('producto_presentaciones')->nullOnDelete();
            $table->timestamps();
            $table->unique(['proveedor_id', 'codigo']);
        });

        Schema::create('ingresos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('proveedor_id')->nullable()->constrained('proveedores')->nullOnDelete();
            $table->foreignId('lote_item_id')->nullable()->unique()->constrained('lote_items')->nullOnDelete(); // una compra SUNAT, una vez
            $table->string('documento', 40)->nullable();
            $table->date('fecha');
            $table->decimal('total', 12, 2)->default(0);           // costo total sin IGV
            $table->string('observacion', 500)->nullable();
            $table->timestamps();
            $table->index(['empresa_id', 'fecha']);
        });

        Schema::create('ingreso_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ingreso_id')->constrained()->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained()->restrictOnDelete();
            $table->foreignId('presentacion_id')->nullable()->constrained('producto_presentaciones')->nullOnDelete();
            $table->string('descripcion_proveedor', 500)->nullable();
            $table->decimal('cantidad', 14, 4);                   // en la presentación elegida
            $table->decimal('factor', 14, 4)->default(1);
            $table->decimal('costo_unitario', 14, 4);             // por unidad base, sin IGV
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ingreso_items');
        Schema::dropIfExists('ingresos');
        Schema::dropIfExists('proveedor_productos');
        Schema::dropIfExists('proveedores');
        Schema::dropIfExists('abonos');
        Schema::table('ventas', fn (Blueprint $t) => $t->dropForeign(['cotizacion_id']));
        Schema::dropIfExists('cotizacion_items');
        Schema::dropIfExists('cotizaciones');
        Schema::table('venta_items', function (Blueprint $t) {
            $t->dropConstrainedForeignId('presentacion_id');
            $t->dropColumn('factor');
        });
        Schema::table('ventas', fn (Blueprint $t) => $t->dropColumn(['forma_pago', 'saldo', 'cotizacion_id']));
        Schema::dropIfExists('producto_precios');
        Schema::dropIfExists('producto_presentaciones');
        Schema::table('productos', fn (Blueprint $t) => $t->dropColumn(['modelo', 'medida', 'ubicacion']));
    }
};
