<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Services\Facturacion\SeeFactory;
use RuntimeException;
use Tests\TestCase;

/** A SUNAT solo se envía con el usuario secundario (salvo MODDATOS en beta). */
class CredencialesSolTest extends TestCase
{
    private function empresa(array $datos): Empresa
    {
        return new Empresa(array_merge(['ruc' => '20000000028', 'produccion' => true,
            'sol_usuario' => 'PRINCIPAL', 'sol_clave' => 'clave-principal'], $datos));
    }

    public function test_con_secundario_todo_sale_con_el_secundario(): void
    {
        $empresa = $this->empresa(['sol2_usuario' => 'EMISOR', 'sol2_clave' => 'clave-emisor']);
        $sees = app(SeeFactory::class);

        $this->assertSame(['EMISOR', 'clave-emisor'], $sees->credenciales($empresa));
        $this->assertSame(['EMISOR', 'clave-emisor'], $sees->credenciales($empresa, true));
        $this->assertTrue($empresa->tieneSolParaEnvio());
    }

    public function test_sin_secundario_nunca_se_envia_con_el_principal(): void
    {
        foreach ([true, false] as $produccion) {
            $empresa = $this->empresa(['produccion' => $produccion]);
            $this->assertFalse($empresa->tieneSolParaEnvio());

            try {
                app(SeeFactory::class)->credenciales($empresa);
                $this->fail('No debió usar el usuario principal.');
            } catch (RuntimeException $e) {
                $this->assertSame(SeeFactory::SIN_SECUNDARIO, $e->getMessage());
            }
        }
    }

    public function test_secundario_sin_clave_no_sirve(): void
    {
        $empresa = $this->empresa(['sol2_usuario' => 'EMISOR']);

        $this->expectException(RuntimeException::class);
        app(SeeFactory::class)->credenciales($empresa);
    }

    public function test_en_beta_con_moddatos_se_usa_moddatos(): void
    {
        $sinSecundario = $this->empresa(['produccion' => false, 'sol_usuario' => 'MODDATOS', 'sol_clave' => 'moddatos']);
        $conSecundario = $this->empresa(['produccion' => false, 'sol_usuario' => 'MODDATOS', 'sol_clave' => 'moddatos',
            'sol2_usuario' => 'EMISOR', 'sol2_clave' => 'clave-emisor']);

        $this->assertSame(['MODDATOS', 'moddatos'], app(SeeFactory::class)->credenciales($sinSecundario));
        $this->assertSame(['MODDATOS', 'moddatos'], app(SeeFactory::class)->credenciales($conSecundario));
        $this->assertTrue($sinSecundario->tieneSolParaEnvio());
    }

    public function test_moddatos_en_produccion_no_vale(): void
    {
        $empresa = $this->empresa(['sol_usuario' => 'MODDATOS', 'sol_clave' => 'moddatos']);

        $this->assertFalse($empresa->tieneSolParaEnvio());
        $this->expectException(RuntimeException::class);
        app(SeeFactory::class)->credenciales($empresa);
    }
}
