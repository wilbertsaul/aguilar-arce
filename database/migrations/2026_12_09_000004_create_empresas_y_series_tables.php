<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Empresa = RUC emisor dentro de una cuenta. Los secretos se guardan cifrados (APP_KEY).
        Schema::create('empresas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cuenta_id')->constrained('cuentas')->cascadeOnDelete();
            // Único global, también entre eliminadas: un RUC pertenece a una sola cuenta.
            $table->char('ruc', 11)->unique();
            $table->string('razon_social');
            $table->string('nombre_comercial')->nullable();
            $table->string('logo_path')->nullable();

            // Domicilio fiscal (debe coincidir con la ficha RUC).
            $table->string('direccion')->nullable();
            $table->char('ubigeo', 6)->nullable();
            $table->string('departamento', 60)->nullable();
            $table->string('provincia', 60)->nullable();
            $table->string('distrito', 60)->nullable();
            $table->string('urbanizacion', 100)->nullable();
            $table->char('cod_establecimiento', 4)->default('0000');
            $table->string('email', 150)->nullable();
            $table->string('telefono', 30)->nullable();

            // Estado en el padrón SUNAT (según json.pe).
            $table->string('sunat_estado', 40)->nullable();
            $table->string('sunat_condicion', 40)->nullable();
            $table->timestamp('sunat_verificado_at')->nullable();

            // Clave SOL principal y secundaria (resumen diario y bajas).
            $table->string('sol_usuario', 30)->nullable();
            $table->text('sol_clave')->nullable();
            $table->string('sol2_usuario', 30)->nullable();
            $table->text('sol2_clave')->nullable();

            // Certificado digital (PEM en disco privado, nombre aleatorio).
            $table->string('certificado_path')->nullable();
            $table->text('certificado_clave')->nullable();
            $table->string('certificado_titular')->nullable();
            $table->timestamp('certificado_vence_at')->nullable();
            $table->boolean('certificado_prueba')->default(false);

            // API SUNAT (SIRE) para Compras.
            $table->text('api_client_id')->nullable();
            $table->text('api_client_secret')->nullable();

            // Ambiente de emisión.
            $table->boolean('produccion')->default(false);
            $table->timestamp('produccion_at')->nullable();
            $table->timestamp('beta_aceptado_at')->nullable();

            $table->boolean('whatsapp_enabled')->default(false);
            $table->string('whatsapp_session', 60)->nullable();

            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->char('tipo_doc', 2);          // 01 factura, 03 boleta, 07 nota de crédito
            $table->char('serie', 4);
            $table->string('ambiente', 12);       // beta | produccion
            $table->unsignedInteger('siguiente')->default(1);
            $table->boolean('activa')->default(true);
            $table->timestamps();
            $table->unique(['empresa_id', 'serie']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('series');
        Schema::dropIfExists('empresas');
    }
};
