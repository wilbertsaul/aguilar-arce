<?php

namespace Tests\Feature;

use App\Livewire\Cuenta\PlanPagos;
use App\Models\Cuenta;
use App\Models\Plan;
use App\Models\User;
use App\Services\CupoService;
use App\Services\Facturacion\CertificadoService;
use App\Services\Facturacion\EmpresaService;
use App\Services\PruebaGratisService;
use App\Services\SuscripcionService;
use Database\Seeders\PlanFacturacionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Prueba gratuita: 15 días, solo beta, cupos reducidos, una vez por DNI/RUC. */
class PruebaGratisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(PlanFacturacionSeeder::class);
    }

    private function registrar(string $email, string $dni = '44556677')
    {
        return $this->post('/registro', [
            'plan' => Plan::SLUG_PRUEBA, 'name' => 'Ana Pérez', 'email' => $email,
            'password' => 'clave1234', 'password_confirmation' => 'clave1234',
            'fact_tipo_doc' => '1', 'fact_num_doc' => $dni, 'fact_nombre' => 'ANA PEREZ', 'acepto' => '1',
        ]);
    }

    private function verificar(User $user)
    {
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->getEmailForVerification()),
        ]);

        return $this->actingAs($user)->get($url);
    }

    private function cuentaConPrueba(string $dni = '44556677'): Cuenta
    {
        $this->registrar('ana@example.com', $dni)->assertRedirect(route('verification.notice'));
        $user = User::where('email', 'ana@example.com')->first();
        $this->verificar($user)->assertRedirect(route('app.inicio'));

        return $user->cuenta();
    }

    public function test_la_prueba_empieza_al_verificar_el_correo(): void
    {
        $this->registrar('ana@example.com')->assertRedirect(route('verification.notice'));
        $user = User::where('email', 'ana@example.com')->first();
        $cuenta = $user->cuenta();

        // Antes de verificar no hay plan: no se puede abusar con correos falsos.
        $this->assertTrue($cuenta->prueba_solicitada);
        $this->assertNull($cuenta->suscripcionVigente());

        $this->verificar($user)->assertRedirect(route('app.inicio'))->assertSessionHas('ok');

        $cuenta->refresh();
        $vigente = $cuenta->suscripcionVigente();
        $this->assertTrue($cuenta->enPrueba());
        $this->assertFalse($cuenta->prueba_solicitada);
        $this->assertSame('activa', $cuenta->estado);
        $this->assertSame(Plan::DIAS_PRUEBA, (int) round(now()->diffInDays($vigente->expira_at)));

        $cupos = app(CupoService::class);
        $this->assertSame(20, $cupos->disponible($cuenta, 'comprobantes'));
        $this->assertSame(10, $cupos->disponible($cuenta, 'consultas_doc'));
        $this->assertSame(20, $cupos->disponible($cuenta, 'compras'));
    }

    public function test_una_sola_prueba_por_documento(): void
    {
        $this->cuentaConPrueba('44556677');
        auth()->logout();

        $this->registrar('otra@example.com', '44556677')->assertSessionHasErrors('fact_num_doc');
        $this->assertNull(User::where('email', 'otra@example.com')->first());

        // Aunque se borre la cuenta original, el documento sigue marcado.
        Cuenta::query()->delete();
        $this->registrar('otra@example.com', '44556677')->assertSessionHasErrors('fact_num_doc');
    }

    public function test_si_el_documento_ya_la_uso_al_verificar_se_va_a_planes(): void
    {
        // Dos registros casi simultáneos con el mismo DNI: el segundo no recibe la prueba.
        $this->registrar('a@example.com', '11223344');
        auth()->logout();
        $this->registrar('b@example.com', '11223344');
        auth()->logout();

        $this->verificar(User::where('email', 'a@example.com')->first())->assertRedirect(route('app.inicio'));
        $this->verificar(User::where('email', 'b@example.com')->first())
            ->assertRedirect(route('app.plan'))->assertSessionHas('error');
        $this->assertNull(User::where('email', 'b@example.com')->first()->cuenta()->suscripcionVigente());
    }

    public function test_los_cupos_de_la_prueba_no_se_renuevan_al_cambiar_de_mes(): void
    {
        $this->travelTo(now()->endOfMonth()->subDays(2));
        $cuenta = $this->cuentaConPrueba();
        $cupos = app(CupoService::class);

        $this->assertTrue($cupos->consumir($cuenta, 'comprobantes', 15));
        $this->travel(5)->days();

        $this->assertSame(5, $cupos->disponible($cuenta->fresh(), 'comprobantes'));
    }

    public function test_cuenta_que_ya_tuvo_plan_no_puede_probar(): void
    {
        $user = User::factory()->create(['rol' => 'cliente']);
        $cuenta = Cuenta::create(['owner_user_id' => $user->id, 'nombre' => 'X', 'fact_tipo_doc' => '1', 'fact_num_doc' => '99887766', 'fact_nombre' => 'X']);
        $cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);
        app(SuscripcionService::class)->activar($user->id, Plan::where('slug', 'fact-basico-mensual')->value('id'), null, $cuenta->id);

        $this->assertNotNull(app(PruebaGratisService::class)->motivoNoDisponible($cuenta));
        $this->expectException(RuntimeException::class);
        app(PruebaGratisService::class)->iniciar($cuenta);
    }

    public function test_pagar_durante_la_prueba_empieza_el_plan_hoy_con_cupos_completos(): void
    {
        $cuenta = $this->cuentaConPrueba();
        app(CupoService::class)->consumir($cuenta, 'comprobantes', 10);
        $this->travel(5)->days();

        $basico = Plan::where('slug', 'fact-basico-mensual')->first();
        app(SuscripcionService::class)->activar($cuenta->owner_user_id, $basico->id, null, $cuenta->id);

        $cuenta->refresh();
        $this->assertFalse($cuenta->enPrueba());
        $this->assertSame(30, (int) round(now()->diffInDays($cuenta->suscripcionVigente()->expira_at)));
        $this->assertSame(150, app(CupoService::class)->disponible($cuenta, 'comprobantes'));
    }

    public function test_la_prueba_no_se_paga_ni_se_reactiva(): void
    {
        $cuenta = $this->cuentaConPrueba();

        $this->actingAs($cuenta->owner)->postJson('/pagos/pedido', ['plan_id' => Plan::where('slug', Plan::SLUG_PRUEBA)->value('id')])
            ->assertStatus(422);

        $this->expectException(RuntimeException::class);
        app(PruebaGratisService::class)->iniciar($cuenta);
    }

    public function test_la_prueba_no_pasa_a_produccion(): void
    {
        $cuenta = $this->cuentaConPrueba();
        $empresa = app(EmpresaService::class)->crear($cuenta, ['ruc' => '20000000001', 'razon_social' => 'Demo SAC']);
        $empresa->update(['direccion' => 'AV. X 1', 'ubigeo' => '080101', 'departamento' => 'CUSCO', 'provincia' => 'CUSCO', 'distrito' => 'CUSCO',
            'sol_usuario' => 'USUARIO1', 'sol_clave' => 'clave']);
        $empresa->update(app(CertificadoService::class)->generarPrueba($empresa));
        // Todo listo como si fuera real: solo la prueba lo impide.
        $empresa->update(['certificado_prueba' => false, 'beta_aceptado_at' => now()]);
        $empresa->refresh();

        $this->assertFalse($empresa->puedePasarAProduccion());

        try {
            app(EmpresaService::class)->pasarAProduccion($empresa);
            $this->fail('Debió impedir el paso a producción.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('prueba gratuita', $e->getMessage());
        } finally {
            app(CertificadoService::class)->borrar($empresa->fresh());
        }
    }

    public function test_cuenta_sin_plan_puede_empezar_la_prueba_desde_plan_y_pagos(): void
    {
        $user = User::factory()->create(['rol' => 'cliente']);
        $cuenta = Cuenta::create(['owner_user_id' => $user->id, 'nombre' => 'X', 'fact_tipo_doc' => '1', 'fact_num_doc' => '55443322', 'fact_nombre' => 'X', 'estado' => 'pendiente_pago']);
        $cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);

        Livewire::actingAs($user)->test(PlanPagos::class, ['cuenta' => $cuenta])
            ->assertSee('Empezar prueba gratis')
            ->call('empezarPrueba')
            ->assertRedirect(route('app.inicio'));

        $this->assertTrue($cuenta->fresh()->enPrueba());
    }

    public function test_paginas_publicas_ofrecen_la_prueba(): void
    {
        $this->get(route('planes'))->assertOk()->assertSee('Pruébalo gratis');
        $this->get(route('registro', ['plan' => Plan::SLUG_PRUEBA]))->assertOk()->assertSee('Crear cuenta y empezar la prueba');
    }
}
