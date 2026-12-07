<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\Plan;
use App\Models\Suscripcion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CulqiWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'culqi.base_url' => 'https://culqi.test',
            'culqi.public_key' => 'pk_test',
            'culqi.secret' => 'sk_test',
        ]);
    }

    private function pedidoPendiente(string $referencia = 'chk_123'): Pedido
    {
        $user = User::factory()->create(['rol' => 'cliente']);
        $plan = Plan::create([
            'nombre' => 'Básico',
            'slug' => 'basico',
            'periodicidad' => 'mensual',
            'consultas' => 50,
            'precio' => 49.90,
        ]);

        return Pedido::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'monto' => 49.90,
            'estado' => 'pendiente',
            'referencia' => $referencia,
        ]);
    }

    public function test_no_requiere_token_csrf(): void
    {
        $this->post('/webhooks/culqi', [])->assertOk();
    }

    public function test_no_activa_por_id_interno_del_pedido(): void
    {
        $pedido = $this->pedidoPendiente();
        Http::fake();

        $this->postJson('/webhooks/culqi', ['id' => (string) $pedido->id])->assertOk();

        $this->assertSame('pendiente', $pedido->fresh()->estado);
        $this->assertSame(0, Suscripcion::count());
        Http::assertNothingSent();
    }

    public function test_ignora_el_status_del_payload_si_culqi_no_confirma(): void
    {
        $pedido = $this->pedidoPendiente();
        Http::fake(['culqi.test/*' => Http::response(['status' => 'pending'])]);

        $this->postJson('/webhooks/culqi', ['data' => ['id' => 'chk_123', 'status' => 'approved']])
            ->assertOk()
            ->assertJson(['procesado' => false]);

        $this->assertSame('pendiente', $pedido->fresh()->estado);
        $this->assertSame(0, Suscripcion::count());
    }

    public function test_activa_cuando_culqi_confirma_el_pago(): void
    {
        $pedido = $this->pedidoPendiente();
        Http::fake(['culqi.test/checkout/chk_123' => Http::response(['status' => 'approved'])]);

        $this->postJson('/webhooks/culqi', ['data' => ['id' => 'chk_123']])
            ->assertOk()
            ->assertJson(['procesado' => true]);

        $pedido->refresh();
        $this->assertSame('pagado', $pedido->estado);
        $this->assertNotNull($pedido->suscripcion_id);

        // Una segunda notificación no crea otra suscripción.
        $this->postJson('/webhooks/culqi', ['data' => ['id' => 'chk_123']])->assertOk();
        $this->assertSame(1, Suscripcion::count());
    }

    public function test_responde_503_si_culqi_no_responde_para_que_reintente(): void
    {
        $pedido = $this->pedidoPendiente();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));

        $this->postJson('/webhooks/culqi', ['data' => ['id' => 'chk_123']])->assertStatus(503);

        $this->assertSame('pendiente', $pedido->fresh()->estado);
    }
}
