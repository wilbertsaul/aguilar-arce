<?php

namespace Tests\Feature;

use App\Models\Cuenta;
use App\Models\Pedido;
use App\Models\Plan;
use App\Models\Suscripcion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Pagos con Culqi: pedido → token del Checkout → cargo en /v2/charges. Sin llamadas reales. */
class PagoCulqiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'culqi.base_url' => 'https://culqi.test',
            'culqi.public_key' => 'pk_test_x',
            'culqi.secret' => 'sk_test_x',
            'culqi.monto_maximo' => 2000,
        ]);
    }

    private function planDescargas(float $precio = 50): Plan
    {
        return Plan::create(['nombre' => 'Básico', 'slug' => 'basico-'.uniqid(), 'periodicidad' => 'mensual', 'consultas' => 100, 'precio' => $precio]);
    }

    private function planFacturacion(float $precio = 59, string $periodicidad = 'mensual'): Plan
    {
        return Plan::create([
            'nombre' => 'Básico', 'slug' => 'fact-'.uniqid(), 'tipo' => 'facturacion', 'periodicidad' => $periodicidad,
            'consultas' => 0, 'precio' => $precio, 'max_empresas' => 1, 'max_usuarios' => 1,
            'cupo_comprobantes' => 150, 'cupo_consultas_doc' => 100, 'cupo_compras' => 100,
        ]);
    }

    private function duenoConCuenta(): array
    {
        $user = User::factory()->create(['rol' => 'cliente']);
        $cuenta = Cuenta::create([
            'owner_user_id' => $user->id, 'nombre' => 'Mi empresa', 'fact_tipo_doc' => '1',
            'fact_num_doc' => '12345678', 'fact_nombre' => 'Cliente Prueba',
        ]);
        $cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);

        return [$user, $cuenta];
    }

    private function cargoAprobado(): void
    {
        Http::fake(['culqi.test/v2/charges' => Http::response([
            'object' => 'charge', 'id' => 'chr_test_abc', 'amount' => 5900, 'currency_code' => 'PEN',
            'outcome' => ['type' => 'venta_exitosa'],
        ], 201)]);
    }

    public function test_crea_pedido_y_devuelve_datos_del_checkout(): void
    {
        [$user] = $this->duenoConCuenta();
        $plan = $this->planFacturacion();

        $this->actingAs($user)->postJson('/pagos/pedido', ['plan_id' => $plan->id])
            ->assertOk()
            ->assertJson(['ok' => true, 'public_key' => 'pk_test_x', 'monto' => 5900, 'yape' => true]);

        $this->assertDatabaseHas('pedidos', ['user_id' => $user->id, 'estado' => 'pendiente']);
    }

    public function test_plan_sobre_2000_no_ofrece_yape(): void
    {
        [$user] = $this->duenoConCuenta();
        $plan = $this->planFacturacion(2990, 'anual');

        $this->actingAs($user)->postJson('/pagos/pedido', ['plan_id' => $plan->id])
            ->assertOk()->assertJson(['yape' => false]);
    }

    public function test_cobro_aprobado_activa_el_plan_de_facturacion_y_sus_cupos(): void
    {
        [$user, $cuenta] = $this->duenoConCuenta();
        $plan = $this->planFacturacion();
        $this->cargoAprobado();

        $id = $this->actingAs($user)->postJson('/pagos/pedido', ['plan_id' => $plan->id])->json('pedido_id');

        $this->postJson('/pagos/cobrar', ['pedido_id' => $id, 'token' => 'tkn_test_abc123'])
            ->assertOk()->assertJson(['ok' => true]);

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://culqi.test/v2/charges'
            && $r->hasHeader('Authorization', 'Bearer sk_test_x')
            && $r['amount'] === 5900 && $r['source_id'] === 'tkn_test_abc123' && $r['currency_code'] === 'PEN');

        $pedido = Pedido::find($id);
        $this->assertSame('pagado', $pedido->estado);
        $this->assertSame('chr_test_abc', $pedido->referencia);
        $this->assertSame('tarjeta', $pedido->metodo);
        $this->assertSame('pendiente', $pedido->comprobante_estado);

        $cuenta->refresh();
        $this->assertSame('activa', $cuenta->estado);
        $sub = $cuenta->suscripcionVigente();
        $this->assertNotNull($sub);
        $this->assertSame($sub->id, $pedido->suscripcion_id);
        $this->assertDatabaseHas('suscripcion_cupos', ['suscripcion_id' => $sub->id, 'recurso' => 'comprobantes', 'incluido' => 150]);
    }

    public function test_un_pedido_no_se_cobra_dos_veces(): void
    {
        [$user] = $this->duenoConCuenta();
        $plan = $this->planFacturacion();
        $this->cargoAprobado();

        $id = $this->actingAs($user)->postJson('/pagos/pedido', ['plan_id' => $plan->id])->json('pedido_id');
        $this->postJson('/pagos/cobrar', ['pedido_id' => $id, 'token' => 'tkn_test_abc123'])->assertOk();
        $this->postJson('/pagos/cobrar', ['pedido_id' => $id, 'token' => 'tkn_test_abc123'])->assertStatus(409);

        Http::assertSentCount(1);
    }

    public function test_rechazo_de_culqi_deja_el_pedido_para_reintentar(): void
    {
        [$user] = $this->duenoConCuenta();
        $plan = $this->planFacturacion();
        Http::fake(['culqi.test/v2/charges' => Http::response([
            'object' => 'error', 'type' => 'card_error', 'user_message' => 'Tu tarjeta no tiene fondos suficientes.', 'merchant_message' => 'insufficient_funds',
        ], 402)]);

        $id = $this->actingAs($user)->postJson('/pagos/pedido', ['plan_id' => $plan->id])->json('pedido_id');

        $this->postJson('/pagos/cobrar', ['pedido_id' => $id, 'token' => 'tkn_test_abc123'])
            ->assertStatus(422)->assertJson(['mensaje' => 'Tu tarjeta no tiene fondos suficientes.']);

        $this->assertSame('pendiente', Pedido::find($id)->estado);
        $this->assertDatabaseCount('suscripciones', 0);
    }

    public function test_yape_sobre_2000_se_rechaza_sin_llamar_a_culqi(): void
    {
        [$user] = $this->duenoConCuenta();
        $plan = $this->planFacturacion(2990, 'anual');
        Http::fake();

        $id = $this->actingAs($user)->postJson('/pagos/pedido', ['plan_id' => $plan->id])->json('pedido_id');

        $this->postJson('/pagos/cobrar', ['pedido_id' => $id, 'token' => 'ype_test_abc123'])->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_sin_respuesta_de_culqi_queda_en_revision_y_no_activa(): void
    {
        [$user] = $this->duenoConCuenta();
        $plan = $this->planFacturacion();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));

        $id = $this->actingAs($user)->postJson('/pagos/pedido', ['plan_id' => $plan->id])->json('pedido_id');

        $this->postJson('/pagos/cobrar', ['pedido_id' => $id, 'token' => 'tkn_test_abc123'])->assertStatus(502);
        $this->assertSame('procesando', Pedido::find($id)->estado);
        $this->assertDatabaseCount('suscripciones', 0);
    }

    public function test_no_se_puede_cobrar_el_pedido_de_otro_usuario(): void
    {
        [$user] = $this->duenoConCuenta();
        $plan = $this->planFacturacion();
        Http::fake();

        $id = $this->actingAs($user)->postJson('/pagos/pedido', ['plan_id' => $plan->id])->json('pedido_id');

        $otro = User::factory()->create(['rol' => 'cliente']);
        $this->actingAs($otro)->postJson('/pagos/cobrar', ['pedido_id' => $id, 'token' => 'tkn_test_abc123'])->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_sin_correo_verificado_no_puede_pagar_facturacion(): void
    {
        [$user] = $this->duenoConCuenta();
        $user->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($user)->postJson('/pagos/pedido', ['plan_id' => $this->planFacturacion()->id])->assertStatus(403);
    }

    public function test_plan_de_descargas_sigue_funcionando(): void
    {
        $user = User::factory()->create(['rol' => 'cliente']);
        $plan = $this->planDescargas();
        $this->cargoAprobado();

        $id = $this->actingAs($user)->postJson('/pagos/pedido', ['plan_id' => $plan->id])->json('pedido_id');
        $this->postJson('/pagos/cobrar', ['pedido_id' => $id, 'token' => 'ype_test_abc123'])->assertOk();

        $this->assertSame('yape', Pedido::find($id)->metodo);
        $this->assertSame(100, $user->suscripcionActiva()->saldo());
    }

    public function test_webhook_no_requiere_csrf_ni_activa_nada(): void
    {
        [$user] = $this->duenoConCuenta();
        $pedido = Pedido::create(['user_id' => $user->id, 'plan_id' => $this->planFacturacion()->id, 'monto' => 59, 'estado' => 'pendiente']);

        $this->post('/webhooks/culqi', ['type' => 'charge.creation.succeeded', 'data' => ['metadata' => ['pedido_id' => $pedido->id]]])->assertOk();

        $this->assertSame('pendiente', $pedido->fresh()->estado);
        $this->assertDatabaseCount('suscripciones', 0);
    }
}
