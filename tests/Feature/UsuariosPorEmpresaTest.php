<?php

namespace Tests\Feature;

use App\Jobs\EnviarComprobante;
use App\Livewire\Catalogo\Clientes;
use App\Livewire\Catalogo\Productos;
use App\Livewire\Cuenta\Equipo;
use App\Livewire\Empresas\Configurar;
use App\Livewire\Empresas\Lista as EmpresasLista;
use App\Livewire\Ventas\Lista as VentasLista;
use App\Models\CajaTurno;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\Lote;
use App\Models\LoteItem;
use App\Models\Plan;
use App\Models\SunatOperacion;
use App\Models\TasaIgv;
use App\Models\User;
use App\Models\Venta;
use App\Notifications\InvitacionEquipo;
use App\Services\EquipoService;
use App\Services\Facturacion\CalculoVenta;
use App\Services\Facturacion\CertificadoService;
use App\Services\Facturacion\EmisionService;
use App\Services\Facturacion\EmpresaService;
use App\Services\SuscripcionService;
use Database\Seeders\EquipoPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Fase 1 del punto de venta: administradores y operadores por empresa, sus
 * cupos, el aislamiento entre empresas de una misma cuenta, el tipo de POS,
 * el régimen de IGV, el logo y la tasa de IGV por fecha.
 */
class UsuariosPorEmpresaTest extends TestCase
{
    use RefreshDatabase;

    private User $dueno;

    private Cuenta $cuenta;

    private Plan $plan;

    private Empresa $a;

    private Empresa $b;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Bus::fake([EnviarComprobante::class]);
        Notification::fake();

        $this->dueno = User::factory()->create(['rol' => 'cliente', 'name' => 'Dueña']);
        $this->cuenta = Cuenta::create(['owner_user_id' => $this->dueno->id, 'nombre' => 'Grupo Secreto', 'fact_tipo_doc' => '1', 'fact_num_doc' => '12345678', 'fact_nombre' => 'X']);
        $this->cuenta->usuarios()->attach($this->dueno->id, ['rol' => 'dueno']);
        // Intermedio: 3 empresas, 3 administradores de empresa y 3 operadores.
        $this->plan = Plan::create(['nombre' => 'Intermedio', 'slug' => 'f-int', 'tipo' => 'facturacion', 'periodicidad' => 'mensual', 'consultas' => 0,
            'precio' => 129, 'max_empresas' => 3, 'max_usuarios' => 3, 'cupo_comprobantes' => 50, 'cupo_consultas_doc' => 5]);
        app(SuscripcionService::class)->activar($this->dueno->id, $this->plan->id, null, $this->cuenta->id);

        $this->a = $this->empresaLista('20000000001', 'Bodega Alfa SAC');
        $this->b = $this->empresaLista('20000000028', 'Hotel Beta SAC');
    }

    private function empresaLista(string $ruc, string $nombre): Empresa
    {
        $e = app(EmpresaService::class)->crear($this->cuenta, ['ruc' => $ruc, 'razon_social' => $nombre]);
        $e->update(['direccion' => 'AV. DEMO 123', 'ubigeo' => '080101', 'departamento' => 'CUSCO', 'provincia' => 'CUSCO', 'distrito' => 'CUSCO',
            'sol_usuario' => 'MODDATOS', 'sol_clave' => 'moddatos']);
        $e->update(app(CertificadoService::class)->generarPrueba($e));

        return $e->fresh();
    }

    /** Persona con acceso solo a $empresa. */
    private function persona(Empresa $empresa, string $rol, string $nombre = 'Persona'): User
    {
        $u = User::factory()->create(['rol' => 'cliente', 'name' => $nombre]);
        $this->cuenta->usuarios()->attach($u->id, ['rol' => 'empresa']);
        $empresa->usuarios()->attach($u->id, ['rol' => $rol]);

        return $u;
    }

    private function venta(Empresa $empresa, array $cambios = []): Comprobante
    {
        return app(EmisionService::class)->emitir($empresa, $this->dueno, array_replace_recursive([
            'tipo_doc' => '03', 'serie' => 'BP01', 'moneda' => 'PEN', 'forma_pago' => 'contado',
            'cliente' => ['tipo_doc' => '1', 'num_doc' => '12345678', 'nombre' => 'Cliente '.$empresa->ruc],
            'items' => [['descripcion' => 'Servicio', 'unidad' => 'ZZ', 'cantidad' => 1, 'precio_unitario' => 118, 'afectacion' => '10']],
        ], $cambios));
    }

    // ---------------------------------------------------------------- Aislamiento

    public function test_quien_es_de_una_empresa_no_alcanza_nada_de_otra_en_ninguna_ruta(): void
    {
        $cB = $this->venta($this->b);
        $cB->update(['xml_path' => 'x/b.xml', 'cdr_path' => 'x/b.zip', 'estado' => 'aceptado']);
        Storage::disk('local')->put('x/b.xml', '<xml/>');
        $this->b->clientes()->create(['tipo_doc' => '1', 'num_doc' => '87654321', 'nombre' => 'HUESPED SECRETO']);
        $this->b->productos()->create(['descripcion' => 'SUITE PRESIDENCIAL', 'unidad' => 'ZZ', 'moneda' => 'PEN', 'precio' => 500, 'afectacion' => '10']);
        $op = SunatOperacion::create(['empresa_id' => $this->b->id, 'comprobante_id' => $cB->id, 'tipo' => 'RC', 'referencia' => 'RC-20261219-9',
            'ambiente' => 'beta', 'fecha_referencia' => today(), 'fecha_envio' => today(), 'motivo' => 'X', 'estado' => 'aceptado', 'xml_path' => 'x/b.xml']);
        $lote = Lote::create(['user_id' => $this->dueno->id, 'empresa_id' => $this->b->id, 'ruc' => $this->b->ruc, 'periodo' => '202612', 'tipo_libro' => 'compras', 'estado' => 'listado']);
        $item = LoteItem::create(['lote_id' => $lote->id, 'ruc_emisor' => '20100000001', 'razon_social_emisor' => 'PROVEEDOR SECRETO', 'tipo_comprobante' => '01',
            'serie' => 'F001', 'correlativo' => '1', 'estado' => 'ok']);
        Storage::disk('local')->put('logos/b.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        $this->b->update(['logo_path' => 'logos/b.png']);

        // Venta del punto de venta de la empresa B (con caja y ticket).
        $this->b->update(['pos_tipo' => 'market']);
        $caja = $this->b->cajas()->create(['nombre' => 'Caja 1']);
        $turno = CajaTurno::create(['empresa_id' => $this->b->id, 'caja_id' => $caja->id, 'user_id' => $this->dueno->id, 'monto_inicial' => 0, 'abierto_at' => now()]);
        $ventaPos = Venta::create(['empresa_id' => $this->b->id, 'user_id' => $this->dueno->id, 'turno_id' => $turno->id, 'numero' => 1, 'clave' => 'secreta-1',
            'documento' => '03', 'cli_nombre' => 'HUESPED SECRETO', 'subtotal' => 118, 'total' => 118, 'pagado' => 118, 'comprobante_id' => $cB->id]);

        $cotizacion = \App\Models\Cotizacion::create(['empresa_id' => $this->b->id, 'user_id' => $this->dueno->id, 'numero' => 1, 'cli_nombre' => 'HUESPED SECRETO',
            'vence' => today()->addDay(), 'subtotal' => 118, 'total' => 118]);

        $ids = ['empresa' => $this->b->id, 'comprobante' => $cB->id, 'operacion' => $op->id, 'item' => $item->id, 'lote' => $lote->id, 'venta' => $ventaPos->id,
            'cotizacion' => $cotizacion->id];
        $secretos = ['HOTEL BETA', 'HUESPED SECRETO', 'SUITE PRESIDENCIAL', 'PROVEEDOR SECRETO', 'Grupo Secreto', 'RC-20261219-9', 'BP01-1'];

        foreach (['admin', 'operador'] as $rol) {
            $u = $this->persona($this->a, $rol, 'Usuario '.$rol);
            $rutas = collect(Route::getRoutes()->getRoutes())
                ->filter(fn ($r) => str_starts_with((string) $r->getName(), 'app.') && in_array('GET', $r->methods(), true));
            $this->assertGreaterThan(15, $rutas->count());

            foreach ($rutas as $r) {
                $params = $r->parameterNames();
                $valores = [];
                foreach ($params as $p) {
                    $valores[$p] = $p === 'tipo' ? ($r->wheres['tipo'] ?? 'xml') : $ids[$p];
                    $valores[$p] = is_string($valores[$p]) && str_contains($valores[$p], '|') ? explode('|', $valores[$p])[0] : $valores[$p];
                }
                $url = route($r->getName(), $valores + ($params === [] ? ['empresa' => $this->b->id] : []));
                $resp = $this->actingAs($u)->get($url);

                if ($params !== [] && $params !== ['tipo']) {
                    $this->assertContains($resp->status(), [403, 404], "{$rol} {$r->getName()} devolvió {$resp->status()}");
                } else {
                    $this->assertContains($resp->status(), [200, 403], "{$rol} {$r->getName()} devolvió {$resp->status()}");
                    foreach ($secretos as $s) {
                        $this->assertStringNotContainsString($s, (string) $resp->getContent(), "{$rol} ve «{$s}» en {$r->getName()}");
                    }
                }
            }
        }
    }

    public function test_el_navegador_no_puede_pedir_una_empresa_ajena_en_livewire(): void
    {
        $this->b->clientes()->create(['tipo_doc' => '1', 'num_doc' => '87654321', 'nombre' => 'HUESPED SECRETO']);
        $cB = $this->venta($this->b);
        $u = $this->persona($this->a, 'admin');

        Livewire::actingAs($u)->test(Clientes::class)->set('empresa', $this->b->id)
            ->assertSet('empresa', $this->a->id)->assertDontSee('HUESPED SECRETO')->assertDontSee('HOTEL BETA');
        Livewire::actingAs($u)->test(VentasLista::class, ['cuenta' => $this->cuenta])->set('empresa', $this->b->id)
            ->assertDontSee('HOTEL BETA')->call('reenviar', $cB->id)->assertSet('mensaje', 'Ese comprobante no se puede reenviar.');
        Livewire::actingAs($u)->test(EmpresasLista::class, ['cuenta' => $this->cuenta])->assertSee('BODEGA ALFA')->assertDontSee('HOTEL BETA');

        Livewire::actingAs($u)->test(Configurar::class, ['empresa' => $this->b])->assertNotFound();
    }

    public function test_los_roles_de_toda_la_cuenta_siguen_viendo_todo(): void
    {
        $emisor = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta->usuarios()->attach($emisor->id, ['rol' => 'emisor']);

        $this->assertEqualsCanonicalizing([$this->a->id, $this->b->id], $emisor->empresasAccesibles()->pluck('id')->all());
        $this->assertTrue($emisor->puede('anular', $this->b));
        $this->assertFalse($emisor->puede('configurar', $this->b));
        $this->assertTrue($this->dueno->puede('cambiar_pos', $this->b));
        $this->actingAs($emisor)->get(route('app.plan'))->assertOk();
    }

    // ---------------------------------------------------------------- Permisos

    public function test_operador_vende_pero_no_anula_ni_cambia_precios_ni_configura(): void
    {
        $op = $this->persona($this->a, 'operador');

        $c = app(EmisionService::class)->emitir($this->a, $op, [
            'tipo_doc' => '03', 'serie' => 'BP01', 'moneda' => 'PEN', 'forma_pago' => 'contado',
            'cliente' => ['tipo_doc' => '1', 'num_doc' => '12345678', 'nombre' => 'Ana'],
            'items' => [['descripcion' => 'Pan', 'unidad' => 'NIU', 'cantidad' => 1, 'precio_unitario' => 1, 'afectacion' => '10']],
        ]);
        $this->assertSame('BP01-1', $c->numeroCompleto());

        $this->assertFalse($op->puede('anular', $this->a));
        $this->assertFalse($op->puede('emitir', $this->b));
        $this->assertTrue($op->puede('clientes', $this->a));

        Livewire::actingAs($op)->test(Productos::class)->call('nuevo')->assertForbidden();
        Livewire::actingAs($op)->test(VentasLista::class, ['cuenta' => $this->cuenta])->call('abrirAnular', $c->id)->call('anular')->assertForbidden();

        $this->actingAs($op)->get(route('app.empresas.configurar', $this->a))->assertForbidden();
        $this->actingAs($op)->get(route('app.equipo'))->assertForbidden();
        $this->actingAs($op)->get(route('app.plan'))->assertForbidden();
        $this->actingAs($op)->get(route('app.inicio'))->assertOk()->assertSee('Emitir comprobante')->assertDontSee('Plan y pagos');
    }

    public function test_admin_de_empresa_configura_su_empresa_pero_no_el_tipo_de_pos_ni_el_plan(): void
    {
        $admin = $this->persona($this->a, 'admin');

        Livewire::actingAs($admin)->test(Configurar::class, ['empresa' => $this->a])
            ->set('afectacion_defecto', '20')->call('guardarIgv')->assertHasNoErrors()
            ->set('pos_tipo', 'market')->call('guardarPos')->assertForbidden();

        $this->assertSame('20', $this->a->fresh()->afectacion_defecto);
        $this->assertSame('ninguno', $this->a->fresh()->pos_tipo);
        $this->actingAs($admin)->get(route('app.plan'))->assertForbidden();
        $this->actingAs($admin)->get(route('app.empresas'))->assertOk()->assertDontSee('Agregar empresa');
    }

    // ---------------------------------------------------------------- Equipo y cupos

    public function test_el_dueno_no_ocupa_lugar_y_hay_cupos_separados_para_administradores_y_operadores(): void
    {
        $equipo = app(EquipoService::class);
        $c = $equipo->cupos($this->cuenta);
        $this->assertSame(['max' => 3, 'usados' => 0, 'libres' => 3], $c['admin']);
        $this->assertSame(3, $c['operador']['max']);

        // Alguien administra una empresa y opera otra: ocupa un solo lugar, de administrador.
        $u = $this->persona($this->a, 'admin');
        $this->b->usuarios()->attach($u->id, ['rol' => 'operador']);
        $this->persona($this->b, 'operador');
        $legado = User::factory()->create();
        $this->cuenta->usuarios()->attach($legado->id, ['rol' => 'lectura']);
        $equipo->invitar($this->cuenta, $this->dueno, 'adm@correo.com', 'admin', $this->b);

        $c = $equipo->cupos($this->cuenta);
        $this->assertSame(2, $c['admin']['usados']);
        $this->assertSame(2, $c['operador']['usados']);

        $equipo->invitar($this->cuenta, $this->dueno, 'adm2@correo.com', 'admin', $this->a);
        $this->expectExceptionMessage('Tu plan permite 3 administradores de empresa');
        $equipo->invitar($this->cuenta, $this->dueno, 'adm3@correo.com', 'admin', $this->a);
    }

    public function test_bajar_de_plan_no_quita_a_nadie_solo_impide_sumar(): void
    {
        $u1 = $this->persona($this->a, 'operador');
        $u2 = $this->persona($this->b, 'operador');
        $this->plan->update(['max_usuarios' => 1, 'max_operadores' => 1]);

        $this->assertNotNull($u1->fresh()->cuenta());
        $this->assertNotNull($u2->fresh()->cuenta());
        $this->expectExceptionMessage('Tu plan permite 1 operador');
        app(EquipoService::class)->invitar($this->cuenta, $this->dueno, 'otro@correo.com', 'operador', $this->a);
    }

    public function test_admin_de_empresa_invita_y_quita_solo_operadores_de_su_empresa(): void
    {
        $equipo = app(EquipoService::class);
        $admin = $this->persona($this->a, 'admin');

        $inv = $equipo->invitar($this->cuenta, $admin, 'cajero@correo.com', 'operador', $this->a);
        $this->assertSame(['empresa', 'operador', $this->a->id], [$inv->rol, $inv->rol_empresa, $inv->empresa_id]);

        Notification::assertSentTo(new AnonymousNotifiable, InvitacionEquipo::class, function (InvitacionEquipo $n, $c, $notifiable) {
            $texto = implode(' ', $n->toMail($notifiable)->introLines);

            return str_contains($texto, 'BODEGA ALFA') && ! str_contains($texto, 'Grupo Secreto');
        });

        foreach ([fn () => $equipo->invitar($this->cuenta, $admin, 'x@correo.com', 'admin', $this->a),
            fn () => $equipo->invitar($this->cuenta, $admin, 'x@correo.com', 'operador', $this->b),
            fn () => $equipo->invitar($this->cuenta, $admin, 'x@correo.com', 'emisor')] as $intento) {
            try {
                $intento();
                $this->fail('Debió rechazarlo.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Solo el dueño', $e->getMessage());
            }
        }

        $opB = $this->persona($this->b, 'operador', 'Ajeno');
        $opA = $this->persona($this->a, 'operador', 'Cajero A');

        Livewire::actingAs($admin)->test(Equipo::class)
            ->assertSee('Cajero A')->assertSee('cajero@correo.com')->assertDontSee('Ajeno')->assertDontSee('Dueña')
            ->call('quitarOperador', $this->b->id, $opB->id)->assertNotFound();

        Livewire::actingAs($admin)->test(Equipo::class)->call('quitarOperador', $this->a->id, $opA->id)->assertSet('error', null);
        $this->assertNull($opA->fresh()->cuenta());
        $this->assertNotNull($opB->fresh()->cuenta());
    }

    public function test_invitado_por_empresa_acepta_y_solo_ve_esa_empresa(): void
    {
        $equipo = app(EquipoService::class);
        $inv = $equipo->invitar($this->cuenta, $this->dueno, 'nueva@correo.com', 'admin', $this->b);
        $user = User::factory()->create(['email' => 'nueva@correo.com', 'rol' => 'cliente']);

        $equipo->aceptar($inv, $user);

        $this->assertSame('empresa', $user->rolEnCuenta());
        $this->assertSame([$this->b->id], $user->empresasAccesibles()->pluck('id')->all());
        $this->assertSame('admin', $user->rolEnEmpresa($this->b));

        // Al salir no conserva asignaciones.
        $equipo->quitar($this->cuenta, $this->dueno, $user->id);
        $this->assertSame(0, \DB::table('empresa_user')->where('user_id', $user->id)->count());
    }

    public function test_el_dueno_cambia_el_acceso_de_un_miembro(): void
    {
        $emisor = User::factory()->create(['rol' => 'cliente', 'name' => 'Beto']);
        $this->cuenta->usuarios()->attach($emisor->id, ['rol' => 'emisor']);

        Livewire::actingAs($this->dueno)->test(Equipo::class)
            ->call('editarAcceso', $emisor->id)->set('accesoRol', 'empresa')
            ->set('accesoEmpresas', [$this->a->id => 'admin', $this->b->id => ''])
            ->call('guardarAcceso')->assertSet('error', null)
            ->assertSee('Administrador de empresa');

        $this->assertSame([$this->a->id], $emisor->empresasAccesibles()->pluck('id')->all());
    }

    // ---------------------------------------------------------------- Alta de empresa

    public function test_alta_exige_tipo_de_pos_e_igv_sin_valores_por_defecto(): void
    {
        $this->plan->update(['max_empresas' => 5]);
        $lw = Livewire::actingAs($this->dueno)->test(EmpresasLista::class, ['cuenta' => $this->cuenta])
            ->call('abrir')->assertSet('pos_tipo', '')->assertSet('afectacion', '')
            ->set('ruc', '20000000044')->set('razon_social', 'Ferretería Gamma')
            ->call('crear')->assertHasErrors(['pos_tipo', 'afectacion']);

        // Sin POS en el plan: solo «Ninguno», validado también en el servidor.
        $lw->set('pos_tipo', 'ferreteria')->set('afectacion', '10')->call('crear')->assertHasErrors('pos_tipo');

        $lw->set('pos_tipo', 'ninguno')->set('afectacion', '20')->set('administrador', 'invitar')->set('admin_email', 'admin@gamma.com')
            ->call('crear')->assertHasNoErrors();

        $e = Empresa::where('ruc', '20000000044')->firstOrFail();
        $this->assertSame(['ninguno', '20'], [$e->pos_tipo, $e->afectacion_defecto]);
        $this->assertDatabaseHas('invitaciones', ['email' => 'admin@gamma.com', 'empresa_id' => $e->id, 'rol_empresa' => 'admin']);

        // Con POS en el plan sí se puede elegir.
        $this->plan->update(['permite_pos' => true]);
        $f = app(EmpresaService::class)->crear($this->cuenta, ['ruc' => '20000000052', 'razon_social' => 'Market Delta', 'pos_tipo' => 'market']);
        $this->assertSame('market', $f->pos_tipo);
        $this->assertSame('ninguno', $this->a->fresh()->pos_tipo);
    }

    public function test_solo_el_dueno_crea_empresas(): void
    {
        $admin = $this->persona($this->a, 'admin');

        Livewire::actingAs($admin)->test(EmpresasLista::class, ['cuenta' => $this->cuenta])->call('abrir')->assertForbidden();
    }

    public function test_el_regimen_de_la_empresa_llega_a_productos_y_lineas_nuevas(): void
    {
        $this->a->update(['afectacion_defecto' => '20']);
        $this->a->productos()->create(['descripcion' => 'Arroz', 'unidad' => 'NIU', 'moneda' => 'PEN', 'precio' => 5, 'afectacion' => '10']);

        Livewire::actingAs($this->dueno)->test(Productos::class)->set('empresa', $this->a->id)->call('nuevo')->assertSet('form.afectacion', '20');

        Livewire::actingAs($this->dueno)->test(Configurar::class, ['empresa' => $this->a])->call('ir', 'venta')
            ->assertSee('1 producto tiene otro tipo de IGV')->call('aplicarIgvAProductos');
        $this->assertSame(['20'], $this->a->productos()->pluck('afectacion')->unique()->values()->all());
    }

    // ---------------------------------------------------------------- Logo

    public function test_logo_se_valida_por_contenido_y_se_reescribe(): void
    {
        $lw = Livewire::actingAs($this->dueno)->test(Configurar::class, ['empresa' => $this->a])->call('ir', 'marca');

        $svg = UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $lw->set('logo', $svg)->call('subirLogo')->assertHasErrors('logo');
        $this->assertNull($this->a->fresh()->logo_path);

        $lw->set('logo', UploadedFile::fake()->image('logo.jpg', 1200, 400))->call('subirLogo')->assertHasNoErrors();
        $ruta = $this->a->fresh()->logo_path;
        [$ancho, $alto, $tipo] = getimagesizefromstring(Storage::disk('local')->get($ruta));
        $this->assertSame([600, 200, IMAGETYPE_PNG], [$ancho, $alto, $tipo]);

        $this->actingAs($this->dueno)->get($this->a->fresh()->logoUrl())->assertOk()->assertHeader('Content-Type', 'image/png');

        $lw->set('color', '#ffff00')->call('guardarMarca')->assertHasErrors('color')
            ->set('color', '#0b5d3b')->set('ticket_ancho', '58')->call('guardarMarca')->assertHasNoErrors();
        $this->assertSame(['#0b5d3b', 58], [$this->a->fresh()->color, $this->a->fresh()->ticket_ancho]);
    }

    // ---------------------------------------------------------------- IGV por fecha

    public function test_tasa_de_igv_por_fecha_y_nota_con_la_tasa_original(): void
    {
        TasaIgv::create(['regimen' => 'mype_turismo', 'desde' => '2026-01-01', 'tasa' => 10.5]);
        TasaIgv::create(['regimen' => 'mype_turismo', 'desde' => '2027-01-01', 'tasa' => 15]);
        $this->b->update(['regimen_igv' => 'mype_turismo']);

        $this->assertSame(18.0, $this->a->tasaIgv(now()->setDate(2026, 12, 31)));
        $this->assertSame(10.5, $this->b->fresh()->tasaIgv(now()->setDate(2026, 12, 31)));
        $this->assertSame(15.0, $this->b->fresh()->tasaIgv(now()->setDate(2027, 1, 1)));

        $this->travelTo(now()->setDate(2026, 12, 31));
        $c = $this->venta($this->b->fresh(), ['items' => [['precio_unitario' => 110.5]]]);
        $this->assertSame([100.0, 10.5, 110.5], [$c->op_gravadas, $c->igv, $c->total]);
        $this->assertSame(10.5, $c->items->first()->tasa_igv);
        $c->update(['estado' => 'aceptado']);

        // Al año siguiente la nota de crédito usa el 10.5 % del comprobante, no el 15 %.
        $this->travelTo(now()->setDate(2027, 1, 1));
        $nota = $this->venta($this->b->fresh(), ['tipo_doc' => '07', 'serie' => 'BC01', 'afectado_id' => $c->id, 'motivo_codigo' => '01',
            'motivo_descripcion' => 'Anulación', 'items' => [['precio_unitario' => 110.5]]]);
        $this->assertSame(10.5, $nota->igv);
        $this->assertSame(10.5, $nota->items->first()->tasa_igv);
    }

    public function test_regimen_especial_solo_se_elige_si_tiene_tasa_cargada(): void
    {
        $this->assertSame(['general'], array_keys(TasaIgv::disponibles()));
        Livewire::actingAs($this->dueno)->test(Configurar::class, ['empresa' => $this->a])
            ->set('regimen_igv', 'mype_turismo')->call('guardarIgv')->assertHasErrors('regimen_igv');

        $l = CalculoVenta::linea(1, 118, '10');
        $this->assertSame([100.0, 18.0, 18.0], [$l['base'], $l['igv'], $l['tasa_igv']]);
    }

    public function test_registro_y_acceso_piden_el_correo_y_no_un_usuario(): void
    {
        $plan = Plan::create(['nombre' => 'Básico', 'slug' => 'fact-basico-mensual', 'tipo' => 'facturacion', 'periodicidad' => 'mensual', 'consultas' => 0,
            'precio' => 59, 'max_empresas' => 1, 'max_usuarios' => 1, 'activo' => true]);
        $this->get(route('registro', ['plan' => $plan->slug]))->assertOk()
            ->assertSee('Tu nombre')->assertDontSee('>Usuario<', false)->assertSee('Con este correo iniciarás sesión')->assertSee('No se usa para iniciar sesión');
        $this->get(route('cliente.login'))->assertOk()->assertSee('Correo electrónico')->assertDontSee('Usuario (email)');
    }

    public function test_seeder_del_equipo_de_prueba_crea_cada_rol_y_se_puede_repetir(): void
    {
        $previo = [$_ENV, $_SERVER];
        foreach (['USUARIO_PRUEBA_PASSWORD' => 'clave-local-1', 'EQUIPO_PRUEBA_DOMINIO' => 'equipo.test'] as $k => $v) {
            $_ENV[$k] = $_SERVER[$k] = $v;
            putenv("{$k}={$v}");
        }

        try {
            $this->seed(EquipoPruebaSeeder::class);
            $this->seed(EquipoPruebaSeeder::class);
        } finally {
            [$_ENV, $_SERVER] = $previo;
            putenv('USUARIO_PRUEBA_PASSWORD');
            putenv('EQUIPO_PRUEBA_DOMINIO');
        }

        $admin = User::where('email', 'admin.bodega@equipo.test')->firstOrFail();
        $cuenta = User::where('email', 'dueno@equipo.test')->firstOrFail()->cuenta();

        $this->assertSame(9, $cuenta->usuarios()->count());
        $this->assertSame(3, $cuenta->empresas()->count());
        $ferreteria = $cuenta->empresas()->where('pos_tipo', 'ferreteria')->firstOrFail();
        $this->assertSame(2000.0, $ferreteria->productos()->where('unidad', 'NIU')->whereNotNull('marca')->orderBy('id')->first()->stock);
        $this->assertSame(2, \App\Models\ProductoPresentacion::where('empresa_id', $ferreteria->id)->count());
        $this->assertTrue($cuenta->empresas()->get()->every->listaParaEmitir());
        $this->assertSame(['BODEGA DE PRUEBA S.A.C.'], $admin->empresasAccesibles()->pluck('razon_social')->all());
        $this->assertSame('admin', $admin->rolEnEmpresa($admin->empresasAccesibles()->first()));
        $this->assertSame('lectura', User::where('email', 'lectura@equipo.test')->first()->rolEnCuenta());
        $this->assertTrue(Hash::check('clave-local-1', $admin->password));
    }
}
