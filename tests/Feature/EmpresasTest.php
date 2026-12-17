<?php

namespace Tests\Feature;

use App\Livewire\Empresas\Configurar;
use App\Livewire\Empresas\Lista;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\Plan;
use App\Models\User;
use App\Services\CupoService;
use App\Services\Facturacion\CertificadoService;
use App\Services\Facturacion\EmpresaService;
use App\Services\Facturacion\PruebaConexion;
use App\Services\Facturacion\SerieService;
use App\Services\SuscripcionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Fase 3: empresas, certificado, SOL y series. Sin llamadas reales a SUNAT ni a json.pe. */
class EmpresasTest extends TestCase
{
    use RefreshDatabase;

    private const RUC = '20000000001';   // dígito verificador válido

    private const RUC2 = '20100070970';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['services.jsonpe.key' => 'test', 'services.jsonpe.base_url' => 'https://jsonpe.test/api', 'consultas.cache_key' => 'k']);
    }

    private function cuentaConPlan(int $maxEmpresas = 1, int $consultas = 5): Cuenta
    {
        $user = User::factory()->create(['rol' => 'cliente']);
        $cuenta = Cuenta::create(['owner_user_id' => $user->id, 'nombre' => 'X', 'fact_tipo_doc' => '1', 'fact_num_doc' => '12345678', 'fact_nombre' => 'X']);
        $cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);
        $plan = Plan::create([
            'nombre' => 'Básico', 'slug' => 'f-'.uniqid(), 'tipo' => 'facturacion', 'periodicidad' => 'mensual', 'consultas' => 0,
            'precio' => 59, 'max_empresas' => $maxEmpresas, 'cupo_consultas_doc' => $consultas, 'cupo_comprobantes' => 10,
        ]);
        app(SuscripcionService::class)->activar($user->id, $plan->id, null, $cuenta->id);

        return $cuenta;
    }

    private function crear(Cuenta $cuenta, string $ruc = self::RUC): Empresa
    {
        return app(EmpresaService::class)->crear($cuenta, ['ruc' => $ruc, 'razon_social' => 'Empresa Demo SAC']);
    }

    private function completar(Empresa $empresa): Empresa
    {
        $empresa->update([
            'direccion' => 'AV. PRUEBA 123', 'ubigeo' => '080101', 'departamento' => 'CUSCO', 'provincia' => 'CUSCO', 'distrito' => 'CUSCO',
            'sol_usuario' => 'MODDATOS', 'sol_clave' => 'moddatos',
        ]);
        $empresa->update(app(CertificadoService::class)->generarPrueba($empresa));

        return $empresa->refresh();
    }

    /** .pfx de prueba emitido para el RUC, protegido con $clave. */
    private function pfx(string $claveArchivo): string
    {
        $c = ['config' => config_path('openssl.cnf')];
        $clave = openssl_pkey_new(['private_key_bits' => 2048] + $c);
        $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'EMPRESA '.self::RUC], $clave, $c), null, $clave, 30, $c);
        openssl_pkcs12_export($cert, $pfx, $clave, $claveArchivo);

        return $pfx;
    }

    public function test_valida_digito_verificador_del_ruc(): void
    {
        $this->assertTrue(EmpresaService::rucValido(self::RUC));
        $this->assertTrue(EmpresaService::rucValido(self::RUC2));
        $this->assertFalse(EmpresaService::rucValido('20000000002'));
        $this->assertFalse(EmpresaService::rucValido('30000000001'));
    }

    public function test_crear_respeta_limite_del_plan_y_ruc_unico(): void
    {
        $cuenta = $this->cuentaConPlan(maxEmpresas: 1);
        $empresa = $this->crear($cuenta);

        $this->assertSame(8, $empresa->series()->count());
        $this->assertSame(['FP01', 'BP01', 'FC01', 'BC01'], $empresa->series()->where('ambiente', 'beta')->orderBy('id')->pluck('serie')->all());

        $this->assertNotNull(app(EmpresaService::class)->motivoNoPuedeCrear($cuenta));
        $this->expectException(RuntimeException::class);
        $this->crear($cuenta, self::RUC2);
    }

    public function test_un_ruc_no_puede_estar_en_dos_cuentas_aunque_se_haya_borrado(): void
    {
        $this->crear($this->cuentaConPlan())->delete();

        $this->expectExceptionMessage('ya está registrado');
        $this->crear($this->cuentaConPlan());
    }

    public function test_sin_plan_vigente_no_crea_empresas(): void
    {
        $cuenta = $this->cuentaConPlan();
        $cuenta->suscripcionVigente()->update(['expira_at' => now()->subDay()]);

        $this->expectExceptionMessage('plan vigente');
        $this->crear($cuenta);
    }

    public function test_no_crea_empresa_con_ruc_no_activo(): void
    {
        $this->expectExceptionMessage('BAJA DE OFICIO');
        app(EmpresaService::class)->crear($this->cuentaConPlan(), ['ruc' => self::RUC, 'razon_social' => 'X', 'sunat_estado' => 'BAJA DE OFICIO']);
    }

    public function test_consulta_ruc_consume_cupo_y_la_cache_no(): void
    {
        $cuenta = $this->cuentaConPlan(consultas: 5);
        Http::fake(['jsonpe.test/*' => Http::response(['success' => true, 'data' => [
            'nombre_o_razon_social' => 'EMPRESA DEMO SAC', 'direccion_completa' => 'AV. SOL 1', 'ubigeo_sunat' => '080101',
            'estado' => 'ACTIVO', 'condicion' => 'HABIDO', 'departamento' => 'CUSCO', 'provincia' => 'CUSCO', 'distrito' => 'CUSCO',
        ]])]);
        $servicio = app(EmpresaService::class);

        $r = $servicio->consultarRuc($cuenta, self::RUC);
        $this->assertTrue($r['ok']);
        $this->assertSame('EMPRESA DEMO SAC', $r['nombre']);
        $this->assertSame(4, app(CupoService::class)->disponible($cuenta, 'consultas_doc'));

        $servicio->consultarRuc($cuenta, self::RUC);
        Http::assertSentCount(1);
        $this->assertSame(4, app(CupoService::class)->disponible($cuenta, 'consultas_doc'));
    }

    public function test_consulta_fallida_por_red_devuelve_el_cupo(): void
    {
        $cuenta = $this->cuentaConPlan(consultas: 5);
        Http::fake(['jsonpe.test/*' => Http::response('error', 500)]);

        $this->assertFalse(app(EmpresaService::class)->consultarRuc($cuenta, self::RUC)['ok']);
        $this->assertSame(5, app(CupoService::class)->disponible($cuenta, 'consultas_doc'));
    }

    public function test_certificado_pfx_con_clave(): void
    {
        $empresa = $this->crear($this->cuentaConPlan());
        $pfx = $this->pfx('secreta');
        $servicio = app(CertificadoService::class);

        try {
            $servicio->guardar($empresa, $pfx, 'otra');
            $this->fail('Debió rechazar la contraseña incorrecta.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('contraseña', $e->getMessage());
        }

        $datos = $servicio->guardar($empresa, $pfx, 'secreta');
        $this->assertStringContainsString(self::RUC, $datos['certificado_titular']);
        $this->assertFalse($datos['certificado_prueba']);
        Storage::disk('local')->assertExists($datos['certificado_path']);
        $this->assertStringContainsString('PRIVATE KEY', Storage::disk('local')->get($datos['certificado_path']));
    }

    public function test_certificado_solo_publico_se_rechaza(): void
    {
        $c = ['config' => config_path('openssl.cnf')];
        $clave = openssl_pkey_new(['private_key_bits' => 2048] + $c);
        openssl_x509_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'X'], $clave, $c), null, $clave, 30, $c), $pem);

        $this->expectExceptionMessage('falta la clave privada');
        app(CertificadoService::class)->guardar($this->crear($this->cuentaConPlan()), $pem);
    }

    public function test_empresa_completa_queda_lista_en_beta_pero_no_pasa_a_produccion(): void
    {
        $empresa = $this->completar($this->crear($this->cuentaConPlan()));

        $this->assertTrue($empresa->listaParaEmitir());
        $this->assertTrue(app(PruebaConexion::class)->ejecutar($empresa)['ok']);

        // Aunque SUNAT haya aceptado una emisión beta, el certificado y el SOL de prueba bloquean producción.
        $empresa->update(['beta_aceptado_at' => now()]);
        $this->assertFalse($empresa->puedePasarAProduccion());
        $this->expectExceptionMessage('certificado digital real');
        app(EmpresaService::class)->pasarAProduccion($empresa);
    }

    public function test_correlativo_de_la_serie_es_consecutivo(): void
    {
        $empresa = $this->crear($this->cuentaConPlan());
        $series = app(SerieService::class);

        $this->assertSame(1, $series->siguiente($empresa, 'FP01'));
        $this->assertSame(2, $series->siguiente($empresa, 'FP01'));
        $this->expectException(RuntimeException::class);
        $series->siguiente($empresa, 'F001'); // serie de producción en una empresa beta
    }

    public function test_claves_cifradas_y_nunca_en_la_vista(): void
    {
        $cuenta = $this->cuentaConPlan();
        $empresa = $this->crear($cuenta);

        $lw = Livewire::actingAs($cuenta->owner)->test(Configurar::class, ['empresa' => $empresa])
            ->set('sol_usuario', 'usuario1')->set('sol_clave', 'ClaveSuperSecreta')
            ->call('guardarSol')->assertHasErrors(['sol2_usuario' => 'required']); // el secundario es obligatorio

        $lw->set('sol_clave', 'ClaveSuperSecreta')->set('sol2_usuario', 'emisor1')->set('sol2_clave', 'OtraClaveSecreta')
            ->call('guardarSol')->assertHasNoErrors()
            ->assertDontSee('ClaveSuperSecreta')->assertDontSee('OtraClaveSecreta')->assertSet('sol_clave', '');

        $empresa->refresh();
        $this->assertSame('USUARIO1', $empresa->sol_usuario);
        $this->assertSame('ClaveSuperSecreta', $empresa->sol_clave);
        $this->assertSame('EMISOR1', $empresa->sol2_usuario);
        $this->assertTrue($empresa->tieneSolParaEnvio());
        $this->assertStringNotContainsString('ClaveSuperSecreta', (string) DB::table('empresas')->value('sol_clave'));
        $this->assertArrayNotHasKey('sol_clave', $empresa->toArray());
    }

    public function test_subir_certificado_desde_la_pantalla(): void
    {
        $cuenta = $this->cuentaConPlan();
        $empresa = $this->crear($cuenta);
        $pfx = $this->pfx('secreta');

        Livewire::actingAs($cuenta->owner)->test(Configurar::class, ['empresa' => $empresa])
            ->set('archivo', UploadedFile::fake()->createWithContent('cert.pfx', $pfx))
            ->set('certificado_clave', 'secreta')
            ->call('subirCertificado')
            ->assertSet('error', null);

        $empresa->refresh();
        $this->assertTrue($empresa->tieneCertificado());
        $this->assertNull($empresa->certificado_clave);
    }

    public function test_series_invalidas_o_repetidas_no_se_guardan(): void
    {
        $cuenta = $this->cuentaConPlan();
        $empresa = $this->crear($cuenta);
        $fp01 = $empresa->series()->where('serie', 'FP01')->first();
        $bp01 = $empresa->series()->where('serie', 'BP01')->first();

        Livewire::actingAs($cuenta->owner)->test(Configurar::class, ['empresa' => $empresa])
            ->set("series.{$bp01->id}.serie", 'F777')
            ->call('guardarSeries')->assertHasErrors(["series.{$bp01->id}.serie"])
            ->set("series.{$bp01->id}.serie", 'B777')
            ->set("series.{$fp01->id}.siguiente", 150)
            ->call('guardarSeries')->assertHasNoErrors();

        $this->assertSame('B777', $bp01->fresh()->serie);
        $this->assertSame(150, $fp01->fresh()->siguiente);
    }

    public function test_otra_cuenta_no_ve_ni_edita_la_empresa(): void
    {
        $empresa = $this->crear($this->cuentaConPlan());
        $intruso = $this->cuentaConPlan()->owner;

        $this->actingAs($intruso)->get(route('app.empresas.configurar', $empresa))->assertNotFound();
        Livewire::actingAs($intruso)->test(Configurar::class, ['empresa' => $empresa])->assertNotFound();
    }

    public function test_usuario_de_lectura_no_puede_cambiar_nada(): void
    {
        $cuenta = $this->cuentaConPlan();
        $empresa = $this->crear($cuenta);
        $lector = User::factory()->create(['rol' => 'cliente']);
        $cuenta->usuarios()->attach($lector->id, ['rol' => 'lectura']);

        $this->actingAs($lector)->get(route('app.empresas.configurar', $empresa))->assertOk()->assertSee('Solo el dueño');
        Livewire::actingAs($lector)->test(Configurar::class, ['empresa' => $empresa])->call('usarSolDePrueba')->assertForbidden();
        $this->assertNull($empresa->fresh()->sol_usuario);
    }

    public function test_alta_desde_la_pantalla(): void
    {
        $cuenta = $this->cuentaConPlan();
        Http::fake();

        Livewire::actingAs($cuenta->owner)->test(Lista::class, ['cuenta' => $cuenta])
            ->call('abrir')
            ->set('ruc', self::RUC)->set('razon_social', 'Mi Empresa SAC')->set('pos_tipo', 'ninguno')->set('afectacion', '20')
            ->call('crear')
            ->assertRedirect(route('app.empresas.configurar', Empresa::first()));

        $this->assertSame('MI EMPRESA SAC', Empresa::first()->razon_social);
        $this->actingAs($cuenta->owner)->get(route('app.empresas'))->assertOk()->assertSee('MI EMPRESA SAC');
    }
}
