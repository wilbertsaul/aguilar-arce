<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Planes del sistema de facturación (propuesta inicial, editable desde el panel
 * admin). El anual cuesta 10 meses y renueva los cupos cada mes.
 */
class PlanFacturacionSeeder extends Seeder
{
    public function run(): void
    {
        $base = [
            'basico' => [
                'nombre' => 'Básico', 'mensual' => 59, 'orden' => 11, 'destacado' => false,
                'max_empresas' => 1, 'max_usuarios' => 1, 'cupo_comprobantes' => 150,
                'cupo_consultas_doc' => 100, 'cupo_compras' => 100,
                'permite_lote' => false, 'permite_whatsapp' => false, 'soporte' => 'Correo',
            ],
            'intermedio' => [
                'nombre' => 'Intermedio', 'mensual' => 129, 'orden' => 12, 'destacado' => true,
                'max_empresas' => 3, 'max_usuarios' => 3, 'cupo_comprobantes' => 800,
                'cupo_consultas_doc' => 400, 'cupo_compras' => 500,
                'permite_lote' => true, 'permite_whatsapp' => true, 'soporte' => 'WhatsApp',
            ],
            'avanzado' => [
                'nombre' => 'Avanzado', 'mensual' => 299, 'orden' => 13, 'destacado' => false,
                'max_empresas' => 10, 'max_usuarios' => 10, 'cupo_comprobantes' => 3000,
                'cupo_consultas_doc' => 1500, 'cupo_compras' => 2000,
                'permite_lote' => true, 'permite_whatsapp' => true, 'soporte' => 'Prioritario',
            ],
        ];

        foreach ($base as $clave => $p) {
            foreach (['mensual' => 1, 'anual' => 10] as $periodicidad => $meses) {
                $beneficios = [
                    $p['max_empresas'].' '.($p['max_empresas'] === 1 ? 'empresa (RUC)' : 'empresas (RUC)'),
                    '1 administrador + '.$p['max_usuarios'].' '.($p['max_usuarios'] === 1 ? 'usuario + ' : 'usuarios + ')
                        .$p['max_usuarios'].' '.($p['max_usuarios'] === 1 ? 'operador' : 'operadores'),
                    number_format($p['cupo_comprobantes']).' comprobantes al mes',
                    number_format($p['cupo_consultas_doc']).' consultas DNI/RUC al mes',
                    number_format($p['cupo_compras']).' descargas de compras al mes',
                ];
                if ($p['permite_lote']) {
                    $beneficios[] = 'Descarga de compras por lote';
                }
                if ($p['permite_whatsapp']) {
                    $beneficios[] = 'Envío por WhatsApp';
                }
                $beneficios[] = 'Soporte: '.$p['soporte'];

                Plan::updateOrCreate(['slug' => 'fact-'.$clave.'-'.$periodicidad], [
                    'nombre' => $p['nombre'],
                    'tipo' => Plan::TIPO_FACTURACION,
                    'periodicidad' => $periodicidad,
                    'consultas' => 0,
                    'precio' => $p['mensual'] * $meses,
                    'beneficios' => $beneficios,
                    'destacado' => $p['destacado'],
                    'orden' => $p['orden'] + ($periodicidad === 'anual' ? 10 : 0),
                    'activo' => true,
                    'max_empresas' => $p['max_empresas'],
                    'max_usuarios' => $p['max_usuarios'],
                    'max_operadores' => $p['max_usuarios'],
                    'cupo_comprobantes' => $p['cupo_comprobantes'],
                    'cupo_consultas_doc' => $p['cupo_consultas_doc'],
                    'cupo_compras' => $p['cupo_compras'],
                    'permite_lote' => $p['permite_lote'],
                    'permite_whatsapp' => $p['permite_whatsapp'],
                    'soporte' => $p['soporte'],
                ]);
            }
        }

        // Prueba gratuita: sin pago, una vez por DNI/RUC y solo en ambiente beta.
        Plan::updateOrCreate(['slug' => Plan::SLUG_PRUEBA], [
            'nombre' => 'Prueba gratuita',
            'tipo' => Plan::TIPO_FACTURACION,
            'periodicidad' => Plan::PERIODICIDAD_PRUEBA,
            'consultas' => 0,
            'precio' => 0,
            'beneficios' => [
                Plan::DIAS_PRUEBA.' días gratis, sin tarjeta',
                '1 empresa (RUC)',
                '20 comprobantes de prueba (ambiente beta de SUNAT, sin validez tributaria)',
                '10 consultas DNI/RUC',
                '20 descargas de compras',
            ],
            'destacado' => false,
            'orden' => 1,
            'activo' => true,
            'max_empresas' => 1,
            'max_usuarios' => 1,
            'max_operadores' => 1,
            'cupo_comprobantes' => 20,
            'cupo_consultas_doc' => 10,
            'cupo_compras' => 20,
            'permite_lote' => false,
            'permite_whatsapp' => false,
            'soporte' => 'Correo',
        ]);
    }
}
