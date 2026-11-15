<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sire_credenciales', function (Blueprint $table) {
            $table->string('sol_principal_usuario', 50)->nullable()->after('sol_clave');
            $table->text('sol_principal_clave')->nullable()->after('sol_principal_usuario');
        });
    }

    public function down(): void
    {
        Schema::table('sire_credenciales', function (Blueprint $table) {
            $table->dropColumn(['sol_principal_usuario', 'sol_principal_clave']);
        });
    }
};