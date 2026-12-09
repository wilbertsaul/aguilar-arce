<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Envío de comprobantes por WhatsApp (WAHA): cada empresa vincula su propio
 * número (una sesión WAHA por empresa) y se registra el envío de cada comprobante.
 */
return new class extends Migration
{
    public function up(): void
    {
        // whatsapp_enabled (envío automático al aceptar) y whatsapp_session ya existen desde la fase 3.
        Schema::table('empresas', function (Blueprint $table) {
            $table->unique('whatsapp_session');
            $table->string('whatsapp_numero', 20)->nullable()->after('whatsapp_session');
            $table->timestamp('whatsapp_vinculado_at')->nullable()->after('whatsapp_numero');
        });

        Schema::table('comprobantes', function (Blueprint $table) {
            // Celular del cliente para el envío automático al aceptarse.
            $table->string('cli_telefono', 20)->nullable()->after('cli_email');
            $table->string('whatsapp_estado', 12)->nullable()->after('enviado_at'); // enviado | error
            $table->string('whatsapp_numero', 20)->nullable()->after('whatsapp_estado');
            $table->timestamp('whatsapp_enviado_at')->nullable()->after('whatsapp_numero');
            $table->string('whatsapp_error', 500)->nullable()->after('whatsapp_enviado_at');
        });
    }

    public function down(): void
    {
        Schema::table('comprobantes', function (Blueprint $table) {
            $table->dropColumn(['cli_telefono', 'whatsapp_estado', 'whatsapp_numero', 'whatsapp_enviado_at', 'whatsapp_error']);
        });

        Schema::table('empresas', function (Blueprint $table) {
            $table->dropUnique(['whatsapp_session']);
            $table->dropColumn(['whatsapp_numero', 'whatsapp_vinculado_at']);
        });
    }
};
