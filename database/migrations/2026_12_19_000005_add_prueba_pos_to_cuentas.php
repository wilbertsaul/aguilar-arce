<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cuentas de prueba que pueden usar el punto de venta aunque su plan aún no lo incluya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cuentas', function (Blueprint $table) {
            $table->boolean('prueba_pos')->default(false)->after('interna');
        });
    }

    public function down(): void
    {
        Schema::table('cuentas', fn (Blueprint $t) => $t->dropColumn('prueba_pos'));
    }
};
