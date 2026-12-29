<?php

namespace Tests\Feature;

use App\Livewire\Cuenta\Equipo;
use App\Models\Cuenta;
use App\Models\Invitacion;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\InvitacionEquipo;
use App\Services\EquipoService;
use App\Services\SuscripcionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Equipo: invitaciones, roles, quitar, traspasar y salir. */
class EquipoTest extends TestCase
{
    use RefreshDatabase;

    private Cuenta $cuenta;

    private User $dueno;

    /** Token capturado del correo enviado (en la base solo está su hash). */
    private ?string $token = null;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->dueno = User::factory()->create(['rol' => 'cliente', 'name' => 'Ana Dueña']);
        $this->cuenta = $this->crearCuenta($this->dueno, 'Mi Negocio', 3);
    }

    private function crearCuenta(User $dueno, string $nombre, int $maxUsuarios): Cuenta
    {
        $cuenta = Cuenta::create(['owner_user_id' => $dueno->id, 'nombre' => $nombre, 'fact_tipo_doc' => '1', 'fact_num_doc' => (string) random_int(10000000, 99999999), 'fact_nombre' => $nombre]);
        $cuenta->usuarios()->attach($dueno->id, ['rol' => 'dueno']);
        $plan = Plan::create(['nombre' => 'P'.$maxUsuarios.$nombre, 'slug' => 'f-'.md5($nombre), 'tipo' => 'facturacion', 'periodicidad' => 'mensual', 'consultas' => 0,
            'precio' => 49, 'max_empresas' => 1, 'max_usuarios' => $maxUsuarios, 'cupo_comprobantes' => 50, 'cupo_consultas_doc' => 5]);
        app(SuscripcionService::class)->activar($dueno->id, $plan->id, null, $cuenta->id);

        return $cuenta;
    }

    private function invitar(string $email = 'nuevo@correo.com', string $rol = 'emisor'): Invitacion
    {
        $inv = app(EquipoService::class)->invitar($this->cuenta, $this->dueno, $email, $rol);

        Notification::assertSentTo(new AnonymousNotifiable, InvitacionEquipo::class, function (InvitacionEquipo $n, $canales, $notifiable) use ($email) {
            if (($notifiable->routes['mail'] ?? null) !== mb_strtolower($email)) {
                return false;
            }
            preg_match('#/invitacion/([^/?]+)#', $n->toMail($notifiable)->actionUrl, $m);
            $this->token = $m[1] ?? null;

            return true;
        });

        return $inv;
    }

    public function test_invitado_nuevo_crea_su_usuario_y_entra_a_la_cuenta(): void
    {
        $inv = $this->invitar('Nuevo@Correo.com');
        $this->assertSame('nuevo@correo.com', $inv->email);
        $this->assertNotNull($this->token);
        $this->assertNotSame($this->token, $inv->token_hash);

        $this->get(route('invitacion.ver', $this->token))->assertOk()->assertSee('Mi Negocio')->assertSee('Crear mi acceso')->assertSee('Tu nombre')->assertDontSee('>Usuario<', false);

        $this->post(route('invitacion.registro', $this->token), ['name' => 'Beto', 'password' => 'clave1234', 'password_confirmation' => 'clave1234'])
            ->assertRedirect(route('app.inicio'));

        $beto = User::where('email', 'nuevo@correo.com')->firstOrFail();
        $this->assertAuthenticatedAs($beto);
        $this->assertSame('emisor', $beto->rolEnCuenta());
        $this->assertNotNull($beto->email_verified_at);
        $this->assertNotNull($inv->fresh()->aceptada_at);

        // El enlace no sirve dos veces.
        $this->get(route('invitacion.ver', $this->token))->assertSee('ya fue aceptada');
    }

    public function test_usuario_existente_inicia_sesion_y_acepta(): void
    {
        $existente = User::factory()->create(['rol' => 'cliente', 'email' => 'cliente@viejo.com']);
        $this->invitar('cliente@viejo.com', 'lectura');

        $this->get(route('invitacion.ver', $this->token))->assertSee('Inicia sesión para aceptar');

        $this->actingAs($existente)->post(route('invitacion.aceptar', $this->token))->assertRedirect(route('app.inicio'));
        $this->assertSame('lectura', $existente->fresh()->rolEnCuenta());
    }

    public function test_otro_correo_no_puede_aceptar(): void
    {
        $this->invitar('nuevo@correo.com');
        $intruso = User::factory()->create(['rol' => 'cliente']);

        $this->actingAs($intruso)->get(route('invitacion.ver', $this->token))->assertSee('Esta invitación es para nuevo@correo.com');
        $this->actingAs($intruso)->post(route('invitacion.aceptar', $this->token))->assertSessionHasErrors('invitacion');
        $this->assertNull($intruso->fresh()->cuenta());
    }

    public function test_limites_al_invitar(): void
    {
        $equipo = app(EquipoService::class);
        $this->invitar('a@correo.com');
        $this->invitar('b@correo.com');
        $this->invitar('c@correo.com');

        // 3 pendientes ocupan los 3 lugares; el dueño no cuenta.
        $this->expectExceptionMessage('Tu plan permite 3 operadores');
        $equipo->invitar($this->cuenta, $this->dueno, 'd@correo.com', 'emisor');
    }

    public function test_no_invita_a_quien_ya_tiene_otra_cuenta_ni_si_no_es_dueno(): void
    {
        $otro = User::factory()->create(['rol' => 'cliente', 'email' => 'otro@dueno.com']);
        $this->crearCuenta($otro, 'Otra', 3);
        $equipo = app(EquipoService::class);

        try {
            $equipo->invitar($this->cuenta, $this->dueno, 'otro@dueno.com', 'emisor');
            $this->fail('Debió rechazar el correo.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('otra cuenta', $e->getMessage());
        }

        $emisor = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta->usuarios()->attach($emisor->id, ['rol' => 'emisor']);
        $this->expectExceptionMessage('Solo el dueño');
        $equipo->invitar($this->cuenta, $emisor, 'x@correo.com', 'emisor');
    }

    public function test_reinvitar_reemplaza_el_enlace_anterior(): void
    {
        $this->invitar('a@correo.com');
        $viejo = $this->token;
        $this->invitar('a@correo.com', 'lectura');

        $this->assertSame(1, Invitacion::count());
        $this->get(route('invitacion.ver', $viejo))->assertSee('no es válido');
    }

    public function test_pantalla_equipo_roles_quitar_y_traspasar(): void
    {
        $beto = User::factory()->create(['rol' => 'cliente', 'name' => 'Beto']);
        $carla = User::factory()->create(['rol' => 'cliente', 'name' => 'Carla']);
        $this->cuenta->usuarios()->attach($beto->id, ['rol' => 'emisor']);
        $this->cuenta->usuarios()->attach($carla->id, ['rol' => 'emisor']);

        $lw = Livewire::actingAs($this->dueno)->test(Equipo::class)
            ->assertSee('2 de 3 operadores')->assertSee('Beto')
            ->call('cambiarRol', $beto->id, 'lectura')->assertSet('error', null);
        $this->assertSame('lectura', $beto->fresh()->rolEnCuenta());

        $lw->call('cambiarRol', $this->dueno->id, 'lectura')->assertSet('error', fn ($e) => str_contains((string) $e, 'dueño'));

        $lw->call('quitar', $carla->id);
        $this->assertNull($carla->fresh()->cuenta());

        $lw->set('traspasoA', $beto->id)->assertSee('pasará a ser el dueño')->call('traspasar');
        $this->cuenta->refresh();
        $this->assertSame($beto->id, $this->cuenta->owner_user_id);
        $this->assertSame('dueno', $beto->fresh()->rolEnCuenta());
        $this->assertSame('emisor', $this->dueno->fresh()->rolEnCuenta());

        // Ya no es dueña: no administra.
        Livewire::actingAs($this->dueno)->test(Equipo::class)->assertDontSee('Invitar a alguien')
            ->call('quitar', $beto->id)->assertSet('error', fn ($e) => str_contains((string) $e, 'Solo el dueño'));
    }

    public function test_miembro_sale_de_la_cuenta(): void
    {
        $beto = User::factory()->create(['rol' => 'cliente']);
        $this->cuenta->usuarios()->attach($beto->id, ['rol' => 'lectura']);

        Livewire::actingAs($beto)->test(Equipo::class)->assertSee('Salir de la cuenta')->call('salir')->assertRedirect(route('cliente.panel'));
        $this->assertNull($beto->fresh()->cuenta());

        Livewire::actingAs($this->dueno)->test(Equipo::class)->call('salir')->assertSet('error', fn ($e) => str_contains((string) $e, 'dueño'));
    }

    public function test_invitar_desde_la_pantalla(): void
    {
        Livewire::actingAs($this->dueno)->test(Equipo::class)
            ->set('email', 'nueva@correo.com')->set('rol', 'lectura')->call('invitar')
            ->assertSet('ok', fn ($m) => str_contains((string) $m, 'nueva@correo.com'))
            ->assertSee('Invitación pendiente')
            ->call('cancelar', Invitacion::firstOrFail()->id)
            ->assertDontSee('Invitación pendiente');

        $this->actingAs($this->dueno)->get(route('app.equipo'))->assertOk()->assertSee('Equipo');
    }
}
