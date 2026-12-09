<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Registro del envío del comprobante por correo al cliente. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comprobantes', function (Blueprint $table) {
            $table->string('correo_estado', 12)->nullable()->after('whatsapp_error'); // enviado | error
            $table->string('correo_email', 150)->nullable()->after('correo_estado');
            $table->timestamp('correo_enviado_at')->nullable()->after('correo_email');
            $table->string('correo_error', 500)->nullable()->after('correo_enviado_at');
        });
    }

    public function down(): void
    {
        Schema::table('comprobantes', function (Blueprint $table) {
            $table->dropColumn(['correo_estado', 'correo_email', 'correo_enviado_at', 'correo_error']);
        });
    }
};
