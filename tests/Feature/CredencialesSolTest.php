<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Services\Facturacion\SeeFactory;
use Tests\TestCase;

/** Con qué usuario SOL se envían comprobantes, resúmenes y bajas. */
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
    }

    public function test_sin_secundario_todo_sale_con_el_principal(): void
    {
        $empresa = $this->empresa([]);
        $sees = app(SeeFactory::class);

        $this->assertSame(['PRINCIPAL', 'clave-principal'], $sees->credenciales($empresa));
        $this->assertSame(['PRINCIPAL', 'clave-principal'], $sees->credenciales($empresa, true));
    }

    public function test_en_beta_con_moddatos_se_usa_moddatos_aunque_haya_secundario(): void
    {
        $empresa = $this->empresa(['produccion' => false, 'sol_usuario' => 'MODDATOS', 'sol_clave' => 'moddatos',
            'sol2_usuario' => 'EMISOR', 'sol2_clave' => 'clave-emisor']);

        $this->assertSame(['MODDATOS', 'moddatos'], app(SeeFactory::class)->credenciales($empresa));
    }

    public function test_secundario_sin_clave_no_se_usa(): void
    {
        $empresa = $this->empresa(['sol2_usuario' => 'EMISOR']);

        $this->assertSame(['PRINCIPAL', 'clave-principal'], app(SeeFactory::class)->credenciales($empresa));
    }
}
