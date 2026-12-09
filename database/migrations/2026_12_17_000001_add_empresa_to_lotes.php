<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compras del sistema de facturación: el lote pertenece a una empresa (un lote
 * por empresa y periodo) y sus ítems guardan los datos del proveedor que trae SIRE.
 * Los lotes del portal de descargas siguen sin empresa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lotes', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable()->after('user_id')->constrained('empresas')->cascadeOnDelete();
            $table->index(['empresa_id', 'periodo']);
        });

        Schema::table('lote_items', function (Blueprint $table) {
            $table->string('razon_social_emisor', 250)->nullable()->after('ruc_emisor');
            $table->char('moneda', 3)->nullable()->after('total');
            $table->index(['lote_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::table('lote_items', function (Blueprint $table) {
            $table->dropIndex(['lote_id', 'estado']);
            $table->dropColumn(['razon_social_emisor', 'moneda']);
        });

        Schema::table('lotes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('empresa_id');
        });
    }
};
