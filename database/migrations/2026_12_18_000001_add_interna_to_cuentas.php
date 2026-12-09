<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cuenta interna de BYT SOLUTION: usa el sistema para emitir sus propios
 * comprobantes (por ejemplo, los del cobro de planes) sin plan ni límites.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cuentas', function (Blueprint $table) {
            $table->boolean('interna')->default(false)->after('estado');
        });
    }

    public function down(): void
    {
        Schema::table('cuentas', function (Blueprint $table) {
            $table->dropColumn('interna');
        });
    }
};
