<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->char('tipo_doc', 1);            // catálogo 06: 1 DNI, 6 RUC, 4 CE, 7 pasaporte, 0 sin documento
            $table->string('num_doc', 15);
            $table->string('nombre');
            $table->string('direccion')->nullable();
            $table->string('email', 150)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->timestamps();
            $table->unique(['empresa_id', 'tipo_doc', 'num_doc']);
        });

        Schema::create('comprobantes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('tipo_doc', 2);            // 01 factura, 03 boleta, 07 nota de crédito
            $table->char('serie', 4);
            $table->unsignedInteger('numero');
            $table->string('ambiente', 12);         // beta | produccion
            $table->date('fecha_emision');
            $table->date('fecha_vencimiento')->nullable();
            $table->char('moneda', 3)->default('PEN');
            $table->string('forma_pago', 10)->default('contado');

            // Adquirente tal como se emitió (no cambia si luego se edita el cliente).
            $table->char('cli_tipo_doc', 1);
            $table->string('cli_num_doc', 15);
            $table->string('cli_nombre');
            $table->string('cli_direccion')->nullable();
            $table->string('cli_email', 150)->nullable();

            $table->decimal('op_gravadas', 14, 2)->default(0);
            $table->decimal('op_exoneradas', 14, 2)->default(0);
            $table->decimal('op_inafectas', 14, 2)->default(0);
            $table->decimal('igv', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('observacion', 500)->nullable();

            // Nota de crédito: comprobante que modifica.
            $table->foreignId('afectado_id')->nullable()->constrained('comprobantes')->restrictOnDelete();
            $table->char('motivo_codigo', 2)->nullable();
            $table->string('motivo_descripcion', 250)->nullable();

            // Estado ante SUNAT: pendiente | enviado | aceptado | observado | rechazado | error | anulado
            $table->string('estado', 12)->default('pendiente');
            $table->string('sunat_codigo', 10)->nullable();
            $table->text('sunat_descripcion')->nullable();
            $table->text('sunat_notas')->nullable();
            $table->string('hash', 100)->nullable();
            $table->string('nombre_xml', 60)->nullable();
            $table->string('xml_path')->nullable();
            $table->string('cdr_path')->nullable();
            $table->unsignedSmallInteger('intentos')->default(0);
            $table->timestamp('enviado_at')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'serie', 'numero']);
            $table->index(['empresa_id', 'fecha_emision']);
            $table->index(['estado', 'updated_at']);
        });

        Schema::create('comprobante_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comprobante_id')->constrained('comprobantes')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->string('codigo', 30)->nullable();
            $table->string('descripcion', 500);
            $table->string('unidad', 3)->default('NIU');     // catálogo 03
            $table->decimal('cantidad', 14, 4);
            $table->decimal('precio_unitario', 16, 6);       // con IGV
            $table->decimal('valor_unitario', 16, 6);        // sin IGV
            $table->char('afectacion', 2)->default('10');   // catálogo 07: 10 gravado, 20 exonerado, 30 inafecto
            $table->decimal('base', 14, 2);
            $table->decimal('igv', 14, 2);
            $table->decimal('total', 14, 2);
            $table->timestamps();
        });

        Schema::create('comprobante_cuotas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comprobante_id')->constrained('comprobantes')->cascadeOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->decimal('monto', 14, 2);
            $table->date('fecha_pago');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comprobante_cuotas');
        Schema::dropIfExists('comprobante_items');
        Schema::dropIfExists('comprobantes');
        Schema::dropIfExists('clientes');
    }
};
