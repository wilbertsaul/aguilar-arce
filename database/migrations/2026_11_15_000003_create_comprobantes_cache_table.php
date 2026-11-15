<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comprobantes_cache', function (Blueprint $table) {
            $table->id();
            $table->string('hash', 64)->unique();
            $table->string('ruc_emisor', 11);
            $table->string('tipo_comprobante', 5);
            $table->string('serie', 10);
            $table->string('correlativo', 20);
            $table->string('xml_path')->nullable();
            $table->string('cdr_path')->nullable();
            $table->string('pdf_path')->nullable();
            $table->string('xml_nombre')->nullable();
            $table->string('cdr_nombre')->nullable();
            $table->unsignedInteger('hits')->default(0);
            $table->timestamp('expira_at');
            $table->timestamps();

            $table->index('expira_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comprobantes_cache');
    }
};
