<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Fase 1 del punto de venta: usuarios por empresa, tipo de POS y régimen de IGV. */
return new class extends Migration
{
    public function up(): void
    {
        // Quien tiene rol "empresa" en la cuenta solo accede a las empresas de esta tabla.
        Schema::create('empresa_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('rol', 12);              // admin | operador
            $table->timestamps();

            $table->unique(['empresa_id', 'user_id']);
        });

        Schema::table('invitaciones', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable()->after('cuenta_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('rol_empresa', 12)->nullable()->after('rol');
        });

        Schema::table('planes', function (Blueprint $table) {
            // null = igual que max_usuarios (un operador por cada administrador de empresa).
            $table->unsignedSmallInteger('max_operadores')->nullable()->after('max_usuarios');
            $table->boolean('permite_pos')->default(false)->after('permite_whatsapp');
        });

        Schema::table('empresas', function (Blueprint $table) {
            $table->string('pos_tipo', 12)->default('ninguno')->after('nombre_comercial');
            $table->char('afectacion_defecto', 2)->default('10')->after('pos_tipo');
            $table->string('regimen_igv', 20)->default('general')->after('afectacion_defecto');
            $table->char('color', 7)->nullable()->after('logo_path');
            $table->unsignedTinyInteger('ticket_ancho')->default(80)->after('color');
            $table->string('ticket_pie', 200)->nullable()->after('ticket_ancho');
        });

        Schema::create('tasas_igv', function (Blueprint $table) {
            $table->id();
            $table->string('regimen', 20);
            $table->date('desde');
            $table->decimal('tasa', 5, 2);          // total: IGV + IPM
            $table->string('nota', 200)->nullable();
            $table->timestamps();

            $table->unique(['regimen', 'desde']);
        });

        DB::table('tasas_igv')->insert([
            'regimen' => 'general', 'desde' => '2011-03-01', 'tasa' => 18, 'nota' => 'Tasa general (IGV + IPM)',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::table('comprobante_items', function (Blueprint $table) {
            $table->decimal('tasa_igv', 5, 2)->default(18)->after('afectacion');
        });

        DB::table('comprobante_items')->where('afectacion', '!=', '10')->update(['tasa_igv' => 0]);

        // Los planes ya no cuentan a quien compró la cuenta: se actualiza el texto que ve el cliente.
        foreach (DB::table('planes')->where('tipo', 'facturacion')->get(['id', 'max_usuarios', 'beneficios']) as $plan) {
            $n = (int) $plan->max_usuarios;
            $beneficios = json_decode((string) $plan->beneficios, true);
            $cambios = ['max_operadores' => $n];

            if (is_array($beneficios)) {
                $cambios['beneficios'] = json_encode(array_map(
                    fn ($b) => in_array($b, ["{$n} usuario", "{$n} usuarios"], true) ? self::textoUsuarios($n) : $b,
                    $beneficios,
                ), JSON_UNESCAPED_UNICODE);
            }

            DB::table('planes')->where('id', $plan->id)->update($cambios);
        }
    }

    private static function textoUsuarios(int $n): string
    {
        return '1 administrador + '.$n.' '.($n === 1 ? 'usuario' : 'usuarios').' + '.$n.' '.($n === 1 ? 'operador' : 'operadores');
    }

    public function down(): void
    {
        Schema::table('comprobante_items', fn (Blueprint $table) => $table->dropColumn('tasa_igv'));
        Schema::dropIfExists('tasas_igv');
        Schema::table('empresas', fn (Blueprint $table) => $table->dropColumn(['pos_tipo', 'afectacion_defecto', 'regimen_igv', 'color', 'ticket_ancho', 'ticket_pie']));
        Schema::table('planes', fn (Blueprint $table) => $table->dropColumn(['max_operadores', 'permite_pos']));
        Schema::table('invitaciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('empresa_id');
            $table->dropColumn('rol_empresa');
        });
        Schema::dropIfExists('empresa_user');
    }
};
