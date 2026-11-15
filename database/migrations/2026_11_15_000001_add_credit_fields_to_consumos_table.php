<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumos', function (Blueprint $table) {
            $table->string('origen', 10)->default('jsonpe')->after('documentos');
            $table->unsignedSmallInteger('creditos_cliente')->default(1)->after('origen');
            $table->unsignedSmallInteger('creditos_jsonpe')->default(0)->after('creditos_cliente');
        });
    }

    public function down(): void
    {
        Schema::table('consumos', function (Blueprint $table) {
            $table->dropColumn(['origen', 'creditos_cliente', 'creditos_jsonpe']);
        });
    }
};
