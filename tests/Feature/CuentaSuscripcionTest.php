<?php

namespace Tests\Feature;

use App\Models\Cuenta;
use App\Models\Plan;
use App\Models\Suscripcion;
use App\Models\User;
use App\Notifications\RecordatorioRenovacion;
use App\Services\CupoService;
use App\Services\SuscripcionService;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CuentaSuscripcionTest extends TestCase
{
    use RefreshDatabase;

    private function planFacturacion(string $periodicidad = 'mensual', int $comprobantes = 3): Plan
    {
        return Plan::create([
            'nombre' => 'Básico', 'slug' => 'fact-'.uniqid(), 'tipo' => 'facturacion', 'periodicidad' => $periodicidad,
            'consultas' => 0, 'precio' => 59, 'cupo_comprobantes' => $comprobantes, 'cupo_consultas_doc' => 2, 'cupo_compras' => 2,
        ]);
    }

    private function cuenta(): Cuenta
    {
        $user = User::factory()->create(['rol' => 'cliente']);
        $cuenta = Cuenta::create(['owner_user_id' => $user->id, 'nombre' => 'X', 'fact_tipo_doc' => '1', 'fact_num_doc' => '12345678', 'fact_nombre' => 'X']);
        $cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);

        return $cuenta;
    }

    private function activar(Cuenta $cuenta, Plan $plan): Suscripcion
    {
        return app(SuscripcionService::class)->activar($cuenta->owner_user_id, $plan->id, null, $cuenta->id);
    }

    public function test_registro_crea_usuario_cuenta_y_envia_verificacion(): void
    {
        Notification::fake();
        $plan = $this->planFacturacion();

        $this->post('/registro', [
            'plan' => $plan->slug, 'name' => 'Ana Pérez', 'email' => 'ana@example.com',
            'password' => 'clave1234', 'password_confirmation' => 'clave1234',
            'fact_tipo_doc' => '6', 'fact_num_doc' => '20123456789', 'fact_nombre' => 'ANA SAC',
            'fact_direccion' => 'Av. Siempre Viva 123', 'acepto' => '1',
        ])->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'ana@example.com')->first();
        $this->assertNotNull($user);
        $this->assertAuthenticatedAs($user);
        $this->assertSame('dueno', $user->rolEnCuenta());
        $this->assertSame('pendiente_pago', $user->cuenta()->estado);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_registro_valida_ruc_y_direccion_para_factura(): void
    {
        $plan = $this->planFacturacion();

        $this->post('/registro', [
            'plan' => $plan->slug, 'name' => 'Ana', 'email' => 'ana@example.com',
            'password' => 'clave1234', 'password_confirmation' => 'clave1234',
            'fact_tipo_doc' => '6', 'fact_num_doc' => '12345678', 'fact_nombre' => 'ANA', 'acepto' => '1',
        ])->assertSessionHasErrors(['fact_num_doc', 'fact_direccion']);

        $this->assertDatabaseCount('cuentas', 0);
    }

    public function test_app_requiere_cuenta(): void
    {
        $sinCuenta = User::factory()->create(['rol' => 'cliente']);
        $this->actingAs($sinCuenta)->get('/app')->assertRedirect(route('planes'));

        $cuenta = $this->cuenta();
        $this->actingAs($cuenta->owner)->get('/app')->assertOk()->assertSee('Sin plan activo');
        $this->actingAs($cuenta->owner)->get('/app/plan')->assertOk()->assertSee('Plan y pagos');
    }

    public function test_renovar_antes_de_vencer_suma_desde_el_vencimiento(): void
    {
        $cuenta = $this->cuenta();
        $plan = $this->planFacturacion();

        $this->travelTo(now()->startOfDay());
        $primera = $this->activar($cuenta, $plan);
        $vence = $primera->expira_at->copy();

        $this->travel(20)->days();
        $renovada = $this->activar($cuenta, $plan);

        $this->assertSame($primera->id, $renovada->id);
        $this->assertTrue($renovada->expira_at->equalTo($vence->addDays(30)));
        $this->assertSame(1, Suscripcion::where('cuenta_id', $cuenta->id)->count());
    }

    public function test_renovar_despues_de_vencer_empieza_desde_hoy(): void
    {
        $cuenta = $this->cuenta();
        $plan = $this->planFacturacion();
        $this->activar($cuenta, $plan);

        $this->travel(40)->days();
        $nueva = $this->activar($cuenta, $plan);

        $this->assertTrue($nueva->expira_at->isSameDay(now()->addDays(30)));
    }

    public function test_activar_descargas_no_vence_la_facturacion(): void
    {
        $cuenta = $this->cuenta();
        $fact = $this->activar($cuenta, $this->planFacturacion());
        $descargas = Plan::create(['nombre' => 'D', 'slug' => 'd', 'periodicidad' => 'mensual', 'consultas' => 10, 'precio' => 50]);

        app(SuscripcionService::class)->activar($cuenta->owner_user_id, $descargas->id);

        $this->assertSame('activa', $fact->fresh()->estado);
        $this->assertSame(10, $cuenta->owner->suscripcionActiva()->saldo());
    }

    public function test_cupo_no_se_pasa_del_limite_y_se_renueva_cada_mes(): void
    {
        $cuenta = $this->cuenta();
        $this->travelTo(now()->setDate(2027, 1, 10));
        $this->activar($cuenta, $this->planFacturacion('anual', 3));
        $cupos = app(CupoService::class);

        $this->assertTrue($cupos->consumir($cuenta, 'comprobantes', 2));
        $this->assertFalse($cupos->consumir($cuenta, 'comprobantes', 2));
        $this->assertTrue($cupos->consumir($cuenta, 'comprobantes'));
        $this->assertFalse($cupos->consumir($cuenta, 'comprobantes'));
        $this->assertSame(0, $cupos->disponible($cuenta, 'comprobantes'));

        $this->travelTo(now()->setDate(2027, 2, 2));
        $this->assertSame(3, $cupos->disponible($cuenta, 'comprobantes'));
        $this->assertTrue($cupos->consumir($cuenta, 'comprobantes'));
    }

    public function test_sin_plan_vigente_no_consume_cupo(): void
    {
        $cuenta = $this->cuenta();
        $this->assertFalse(app(CupoService::class)->consumir($cuenta, 'comprobantes'));
        $this->assertTrue($cuenta->soloLectura());
    }

    public function test_vencer_y_recordar(): void
    {
        Notification::fake();
        $this->travelTo(now()->startOfDay()->setTime(8, 0));

        $c7 = $this->cuenta();
        $s7 = $this->activar($c7, $this->planFacturacion());
        $s7->update(['expira_at' => now()->addDays(7)]);

        $cVencida = $this->cuenta();
        $sv = $this->activar($cVencida, $this->planFacturacion());
        $sv->update(['expira_at' => now()->subHour()]);

        $this->artisan('suscripciones:recordar')->assertSuccessful();
        Notification::assertSentTo($c7->owner, RecordatorioRenovacion::class, fn ($n) => $n->dias === 7);
        Notification::assertNotSentTo($cVencida->owner, RecordatorioRenovacion::class);

        $this->artisan('suscripciones:vencer')->assertSuccessful();
        $this->assertSame('vencida', $sv->fresh()->estado);
        $this->assertSame('activa', $s7->fresh()->estado);
    }
}
