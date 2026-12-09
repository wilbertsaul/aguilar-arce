<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planes', function (Blueprint $table) {
            // descargas = paquetes actuales (/paquetes); facturacion = planes del sistema de facturación.
            $table->string('tipo', 20)->default('descargas')->after('slug');
            $table->unsignedSmallInteger('max_empresas')->default(0)->after('consultas');
            $table->unsignedSmallInteger('max_usuarios')->default(0)->after('max_empresas');
            $table->unsignedInteger('cupo_comprobantes')->default(0)->after('max_usuarios');
            $table->unsignedInteger('cupo_consultas_doc')->default(0)->after('cupo_comprobantes');
            $table->unsignedInteger('cupo_compras')->default(0)->after('cupo_consultas_doc');
            $table->boolean('permite_lote')->default(false)->after('cupo_compras');
            $table->boolean('permite_whatsapp')->default(false)->after('permite_lote');
            $table->string('soporte', 40)->nullable()->after('permite_whatsapp');
            $table->index(['tipo', 'activo']);
        });
    }

    public function down(): void
    {
        Schema::table('planes', function (Blueprint $table) {
            $table->dropIndex(['tipo', 'activo']);
            $table->dropColumn([
                'tipo', 'max_empresas', 'max_usuarios', 'cupo_comprobantes', 'cupo_consultas_doc',
                'cupo_compras', 'permite_lote', 'permite_whatsapp', 'soporte',
            ]);
        });
    }
};
