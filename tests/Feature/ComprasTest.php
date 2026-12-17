<?php

namespace Tests\Feature;

use App\Livewire\Compras\Lista;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\JsonpeConsumo;
use App\Models\Lote;
use App\Models\LoteItem;
use App\Models\Plan;
use App\Models\SscoSujeto;
use App\Models\User;
use App\Services\Creditos\ComprobanteCacheService;
use App\Services\CupoService;
use App\Services\Facturacion\ComprasService;
use App\Services\Facturacion\EmpresaService;
use App\Services\JsonPe\JsonPeClientService;
use App\Services\Sunat\PdfComprobanteService;
use App\Services\Sunat\SireRceService;
use App\Services\SuscripcionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

/** Compras por empresa: SIRE (lista gratis) + json.pe (descarga con cupo del plan). */
class ComprasTest extends TestCase
{
    use RefreshDatabase;

    private User $dueno;

    private Cuenta $cuenta;

    private Empresa $empresa;

    private string $periodo;

    /** Comprobantes que devuelve la propuesta de SIRE simulada. */
    private array $propuesta;

    /** Llamadas a json.pe /sunat/xml. */
    private int $llamadasJsonpe = 0;

    private bool $jsonpeFalla = false;

    /** Usuario SOL con el que se listó en SIRE y se descargó de json.pe. */
    private array $usuariosSire = [];

    private array $usuariosDescarga = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['jsonpe.presupuesto.facturacion' => 5000]);

        $this->periodo = now()->format('Ym');
        $this->propuesta = [
            $this->fila('20999999991', 'PROVEEDOR UNO SAC', 'F001', '00000123', '118.00'),
            $this->fila('20888888881', 'PROVEEDOR DOS EIRL', 'E001', '45', '50.00'),
        ];

        $this->mock(SireRceService::class, function (MockInterface $m) {
            $m->shouldReceive('getPropuestaComprobantes')->andReturnUsing(function ($credencial) {
                $this->usuariosSire[] = $credencial->sol_usuario;

                return $this->propuesta;
            });
        });
        $this->mock(JsonPeClientService::class, function (MockInterface $m) {
            $m->shouldReceive('isConfigured')->andReturn(true);
            $m->shouldReceive('descargarXml')->andReturnUsing(function (string $ruc, string $solUser) {
                $this->llamadasJsonpe++;
                $this->usuariosDescarga[] = $solUser;
                if ($this->jsonpeFalla) {
                    throw new \RuntimeException('json.pe: comprobante no encontrado');
                }

                return ['xml' => '<Invoice/>', 'xml_nombre' => 'x.xml', 'cdr' => '<ApplicationResponse/>', 'cdr_nombre' => 'R-x.xml'];
            });
            $m->shouldReceive('descargarCdr')->andReturn(null);
        });
        $this->mock(PdfComprobanteService::class, fn ($m) => $m->shouldReceive('generar')->andReturn('%PDF-prueba'));

        [$this->dueno, $this->cuenta, $this->empresa] = $this->cuentaConEmpresa('20000000001', cupo: 2, lote: true);
    }

    private function fila(string $ruc, string $nombre, string $serie, string $numero, string $total): array
    {
        return ['ruc_receptor' => '20000000001', 'ruc' => $ruc, 'razon_social' => $nombre, 'tipo' => '01',
            'serie' => $serie, 'numero' => $numero, 'fecha' => now()->format('d/m/Y'), 'total' => $total, 'moneda' => 'PEN'];
    }

    private function cuentaConEmpresa(string $ruc, int $cupo, bool $lote): array
    {
        $user = User::factory()->create(['rol' => 'cliente']);
        $cuenta = Cuenta::create(['owner_user_id' => $user->id, 'nombre' => 'C'.$ruc, 'fact_tipo_doc' => '1', 'fact_num_doc' => '12345678', 'fact_nombre' => 'X']);
        $cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);
        $plan = Plan::create(['nombre' => 'P'.$ruc, 'slug' => 'f-'.$ruc, 'tipo' => 'facturacion', 'periodicidad' => 'mensual', 'consultas' => 0,
            'precio' => 49, 'max_empresas' => 1, 'cupo_comprobantes' => 50, 'cupo_consultas_doc' => 5, 'cupo_compras' => $cupo, 'permite_lote' => $lote]);
        app(SuscripcionService::class)->activar($user->id, $plan->id, null, $cuenta->id);
        $empresa = app(EmpresaService::class)->crear($cuenta, ['ruc' => $ruc, 'razon_social' => 'Empresa '.$ruc]);
        $empresa->update(['sol_usuario' => 'USUARIO1', 'sol_clave' => 'clave-sol', 'api_client_id' => 'id-api', 'api_client_secret' => 'secreto-api']);

        return [$user, $cuenta, $empresa->fresh()];
    }

    private function listar(): Lote
    {
        return app(ComprasService::class)->listar($this->empresa, $this->periodo, $this->dueno)->fresh();
    }

    public function test_listar_sire_no_descarga_ni_gasta(): void
    {
        $lote = $this->listar();

        $this->assertSame('listado', $lote->estado);
        $this->assertSame(2, $lote->total_items);
        $this->assertSame(['listado'], $lote->items()->pluck('estado')->unique()->values()->all());
        $this->assertSame('PROVEEDOR UNO SAC', $lote->items()->where('serie', 'F001')->value('razon_social_emisor'));
        $this->assertSame('123', $lote->items()->where('serie', 'F001')->value('correlativo'));
        $this->assertSame(0, $this->llamadasJsonpe);
        $this->assertSame(2, app(CupoService::class)->disponible($this->cuenta, 'compras'));
    }

    public function test_compras_usa_el_usuario_principal_y_nunca_el_secundario(): void
    {
        $this->empresa->update(['sol2_usuario' => 'EMISOR1', 'sol2_clave' => 'clave-emisor']);

        $item = $this->listar()->items()->where('serie', 'F001')->first();
        app(ComprasService::class)->descargar($item);

        $this->assertSame('ok', $item->fresh()->estado);
        $this->assertSame(['USUARIO1'], array_values(array_unique($this->usuariosSire)));
        $this->assertSame(['USUARIO1'], $this->usuariosDescarga);
    }

    public function test_volver_a_listar_agrega_nuevos_y_conserva_descargados(): void
    {
        $lote = $this->listar();
        app(ComprasService::class)->descargar($lote->items()->where('serie', 'F001')->first());

        $this->propuesta[] = $this->fila('20777777771', 'PROVEEDOR TRES SA', 'F002', '9', '10.00');
        $lote = $this->listar();

        $this->assertSame(3, $lote->total_items);
        $this->assertSame('ok', $lote->items()->where('serie', 'F001')->value('estado'));
        $this->assertSame('listado', $lote->items()->where('serie', 'F002')->value('estado'));
    }

    public function test_descarga_individual_usa_cupo_y_guarda_archivos(): void
    {
        $item = $this->listar()->items()->where('serie', 'F001')->first();

        app(ComprasService::class)->descargar($item);

        $item->refresh();
        $this->assertSame('ok', $item->estado);
        $this->assertSame('jsonpe', $item->origen);
        Storage::disk('local')->assertExists([$item->archivo('xml'), $item->archivo('cdr'), $item->archivo('pdf')]);
        $this->assertSame(1, app(CupoService::class)->disponible($this->cuenta, 'compras'));
        $this->assertSame(10, (int) JsonpeConsumo::where('funcion', 'facturacion')->sum('creditos'));
        $this->assertSame(1, $item->lote->fresh()->items_ok);
    }

    public function test_lo_que_sale_de_cache_no_usa_cupo(): void
    {
        $cache = app(ComprobanteCacheService::class);
        $cache->put($cache->hash('20999999991', '01', 'F001', '123'), '20999999991', '01', 'F001', '123', ['xml' => '<Invoice/>']);
        $item = $this->listar()->items()->where('serie', 'F001')->first();

        app(ComprasService::class)->descargar($item);

        $this->assertSame('cache', $item->fresh()->origen);
        $this->assertSame(0, $this->llamadasJsonpe);
        $this->assertSame(2, app(CupoService::class)->disponible($this->cuenta, 'compras'));
    }

    public function test_sin_cupo_no_llama_a_jsonpe(): void
    {
        $this->propuesta[] = $this->fila('20777777771', 'PROVEEDOR TRES SA', 'F002', '9', '10.00');
        $lote = $this->listar();

        $this->assertSame(3, app(ComprasService::class)->descargarTodo($lote));

        $this->assertSame(2, $this->llamadasJsonpe);
        $this->assertSame(1, $lote->items()->where('estado', 'sin_credito')->count());
        $this->assertSame(2, $lote->fresh()->items_ok);
        $this->assertSame(1, $lote->fresh()->items_error);

        $this->expectExceptionMessage('Ya usaste todas las descargas');
        app(ComprasService::class)->descargar($lote->items()->where('estado', 'sin_credito')->first());
    }

    public function test_fallo_de_jsonpe_devuelve_el_cupo_y_se_puede_reintentar(): void
    {
        $this->jsonpeFalla = true;
        $item = $this->listar()->items()->where('serie', 'F001')->first();

        app(ComprasService::class)->descargar($item);

        $this->assertSame('error', $item->fresh()->estado);
        $this->assertSame(2, app(CupoService::class)->disponible($this->cuenta, 'compras'));
        $this->assertTrue(JsonpeConsumo::where('funcion', 'facturacion')->first()->meta['fallido']);

        $this->jsonpeFalla = false;
        app(ComprasService::class)->descargar($item->fresh());

        $this->assertSame('ok', $item->fresh()->estado);
        $this->assertSame(0, $item->lote->fresh()->items_error);
        $this->assertSame(1, $item->lote->fresh()->items_ok);
    }

    public function test_descargar_todo_requiere_plan_con_lote(): void
    {
        [$user, , $empresa] = $this->cuentaConEmpresa('20000000028', cupo: 10, lote: false);
        $lote = app(ComprasService::class)->listar($empresa, $this->periodo, $user);

        $this->expectExceptionMessage('plan Intermedio');
        app(ComprasService::class)->descargarTodo($lote);
    }

    public function test_sin_sol_real_o_sin_api_no_se_puede_listar(): void
    {
        $this->empresa->update(['api_client_id' => null, 'api_client_secret' => null]);
        $this->assertStringContainsString('API SUNAT', app(ComprasService::class)->motivoNoDisponible($this->empresa->fresh()));

        $this->empresa->update(['api_client_id' => 'id', 'api_client_secret' => 'x']);
        $this->empresa->fresh()->usarSolDePrueba();
        $this->assertStringContainsString('MODDATOS', app(ComprasService::class)->motivoNoDisponible($this->empresa->fresh()));

        $this->expectException(\RuntimeException::class);
        app(ComprasService::class)->listar($this->empresa->fresh(), $this->periodo, $this->dueno);
    }

    public function test_periodo_futuro_no_es_valido(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(ComprasService::class)->listar($this->empresa, now()->addMonth()->format('Ym'), $this->dueno);
    }

    public function test_archivos_excel_y_zip_solo_para_la_cuenta(): void
    {
        $lote = $this->listar();
        $item = $lote->items()->where('serie', 'F001')->first();
        app(ComprasService::class)->descargar($item);

        $this->actingAs($this->dueno)->get(route('app.compras.archivo', [$item, 'xml']))->assertOk();
        $this->actingAs($this->dueno)->get(route('app.compras.archivo', [$item, 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->dueno)->get(route('app.compras.zip', $lote))->assertOk();
        $this->actingAs($this->dueno)->get(route('app.compras.excel', $lote))->assertOk();

        [$otro] = $this->cuentaConEmpresa('20000000036', cupo: 1, lote: false);
        $this->actingAs($otro)->get(route('app.compras.archivo', [$item, 'xml']))->assertNotFound();
        $this->actingAs($otro)->get(route('app.compras.zip', $lote))->assertNotFound();
        $this->actingAs($otro)->get(route('app.compras.excel', $lote))->assertNotFound();
    }

    public function test_pantalla_y_rol_de_solo_lectura(): void
    {
        $this->listar();
        $this->actingAs($this->dueno)->get(route('app.compras'))->assertOk()->assertSee('PROVEEDOR UNO SAC');

        $lector = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta->usuarios()->attach($lector->id, ['rol' => 'lectura']);

        Livewire::actingAs($lector)->test(Lista::class)
            ->assertSee('PROVEEDOR DOS EIRL')
            ->assertDontSee('Actualizar desde SIRE')
            ->call('listar')->assertForbidden();
    }

    public function test_el_portal_de_descargas_no_ve_lotes_de_compras(): void
    {
        $lote = $this->listar();

        $this->assertNull(Lote::whereNull('empresa_id')->find($lote->id));
        $this->assertTrue($lote->esCompras());
        $this->assertSame(LoteItem::DESCARGABLES, ['listado', 'error', 'sin_credito']);
    }

    public function test_descargar_seleccion_ignora_ajenos_y_lo_ya_descargado(): void
    {
        $lote = $this->listar();
        [, , $otraEmpresa] = $this->cuentaConEmpresa('20000000044', cupo: 5, lote: true);
        $ajeno = app(ComprasService::class)->listar($otraEmpresa, $this->periodo, $otraEmpresa->cuenta->owner)->fresh()->items()->first();
        $ids = $lote->items()->pluck('id')->all();

        $n = app(ComprasService::class)->descargarSeleccion($lote, [...$ids, $ajeno->id]);

        $this->assertSame(2, $n);
        $this->assertSame(2, $this->llamadasJsonpe);
        $this->assertSame('listado', $ajeno->fresh()->estado);

        // Repetir no vuelve a pedir ni gasta cupo.
        $this->assertSame(0, app(ComprasService::class)->descargarSeleccion($lote->fresh(), $ids));
        $this->assertSame(2, $this->llamadasJsonpe);
    }

    public function test_descargar_seleccion_respeta_el_limite_y_el_plan(): void
    {
        $lote = $this->listar();
        $this->assertSame(1, app(ComprasService::class)->descargarSeleccion($lote, $lote->items()->pluck('id')->all(), 1));
        $this->assertSame(1, $lote->items()->where('estado', 'ok')->count());

        [$sinLote, , $empresa] = $this->cuentaConEmpresa('20000000052', cupo: 5, lote: false);
        $otro = app(ComprasService::class)->listar($empresa, $this->periodo, $sinLote)->fresh();
        $this->expectExceptionMessage('desde el plan Intermedio');
        app(ComprasService::class)->descargarSeleccion($otro, $otro->items()->pluck('id')->all());
    }

    public function test_pantalla_resume_antes_de_descargar_y_avisa_si_no_alcanza(): void
    {
        $this->propuesta[] = $this->fila('20777777771', 'PROVEEDOR TRES SA', 'F002', '9', '10.00');
        $lote = $this->listar();
        $ids = $lote->items()->pluck('id')->map(fn ($id) => (string) $id)->all();

        Livewire::actingAs($this->dueno)->test(Lista::class)
            ->set('seleccion', $ids)
            ->call('prepararDescarga')
            ->assertSet('resumen.pedir', 3)
            ->assertSet('resumen.cupo', 2)
            ->assertSee('Tus descargas no alcanzan para todos')
            ->assertSee('Descargar solo 2')
            ->call('confirmarDescarga', 2)
            ->assertSet('seleccion', []);

        $this->assertSame(2, $lote->items()->where('estado', 'ok')->count());
        $this->assertSame(2, $this->llamadasJsonpe);
    }

    public function test_elegir_todo_el_filtro_y_reintentar_los_fallidos(): void
    {
        $lote = $this->listar();
        $this->jsonpeFalla = true;

        Livewire::actingAs($this->dueno)->test(Lista::class)
            ->set('buscar', 'PROVEEDOR UNO')
            ->call('elegirTodoElFiltro')
            ->call('prepararDescarga')->assertSet('resumen.pedir', 1)
            ->call('confirmarDescarga');
        $this->assertSame('error', $lote->items()->where('serie', 'F001')->value('estado'));
        $this->assertSame('listado', $lote->items()->where('serie', 'E001')->value('estado'));

        $this->jsonpeFalla = false;
        Livewire::actingAs($this->dueno)->test(Lista::class)
            ->assertSee('Reintentar los fallidos')
            ->call('reintentarFallidos');
        $this->assertSame('ok', $lote->items()->where('serie', 'F001')->value('estado'));
    }

    public function test_zip_de_los_seleccionados_solo_lleva_lo_elegido(): void
    {
        $lote = $this->listar();
        app(ComprasService::class)->descargarTodo($lote);
        $uno = $lote->items()->where('serie', 'F001')->first();

        Livewire::actingAs($this->dueno)->test(Lista::class)
            ->set('seleccion', [(string) $uno->id])
            ->call('zipSeleccion')
            ->assertRedirect(route('app.compras.zip', ['lote' => $lote->id, 'seleccion' => 1]));

        $r = $this->actingAs($this->dueno)->withSession(['compras-zip.'.$lote->id => [$uno->id]])
            ->get(route('app.compras.zip', ['lote' => $lote->id, 'seleccion' => 1]))->assertOk();
        $zip = new \ZipArchive;
        $zip->open($r->baseResponse->getFile()->getPathname());
        $nombres = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i));
        $this->assertTrue($nombres->contains(fn ($n) => str_contains($n, 'F001')));
        $this->assertFalse($nombres->contains(fn ($n) => str_contains($n, 'E001')));
    }

    public function test_sin_pdf_dice_pdf_no_disponible(): void
    {
        $lote = $this->listar();
        app(ComprasService::class)->descargarTodo($lote);
        Storage::disk('local')->delete($lote->items()->where('serie', 'F001')->first()->archivo('pdf'));

        Livewire::actingAs($this->dueno)->test(Lista::class)->assertSee('PDF no disponible');
    }

    public function test_marca_a_los_proveedores_de_la_lista_ssco(): void
    {
        $this->listar();
        SscoSujeto::create(['ruc' => '20888888881', 'lista' => 'ssco', 'razon_social' => 'PROVEEDOR DOS EIRL']);

        Livewire::actingAs($this->dueno)->test(Lista::class)
            ->assertSee('Figura en la lista SSCO')
            ->assertSee('1 comprobante es de un proveedor que figura')
            ->set('soloSsco', true)
            ->assertSee('PROVEEDOR DOS EIRL')
            ->assertDontSee('PROVEEDOR UNO SAC');
    }
}
