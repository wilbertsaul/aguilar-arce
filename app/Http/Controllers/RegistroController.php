<?php

namespace App\Http\Controllers;

use App\Models\Cuenta;
use App\Models\Plan;
use App\Models\User;
use App\Services\PruebaGratisService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * Autoregistro del sistema de facturación: /planes → /registro → verificar
 * correo → pagar el plan en /app/plan.
 */
class RegistroController extends Controller
{
    public function __construct(private readonly PruebaGratisService $pruebas) {}

    public function planes(): View
    {
        $planes = Plan::facturacion()->where('activo', true)->orderBy('orden')->get();

        return view('pages.planes-facturacion', [
            'mensuales' => $planes->where('periodicidad', 'mensual')->values(),
            'anuales' => $planes->where('periodicidad', 'anual')->values(),
            'prueba' => $planes->first(fn (Plan $p) => $p->esPrueba()),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $plan = Plan::facturacion()->where('activo', true)->where('slug', (string) $request->query('plan'))->first();

        if (! $plan) {
            return redirect()->route('planes')->with('error', 'Elige un plan para registrarte.');
        }

        return view('auth.registro', ['plan' => $plan]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'plan' => ['required', 'string', Rule::exists('planes', 'slug')->where('tipo', Plan::TIPO_FACTURACION)->where('activo', true)],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:150', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'fact_tipo_doc' => ['required', Rule::in(['1', '6'])],
            'fact_num_doc' => ['required', 'string', $request->input('fact_tipo_doc') === '6' ? 'regex:/^(10|15|16|17|20)\d{9}$/' : 'regex:/^\d{8}$/'],
            'fact_nombre' => ['required', 'string', 'max:200'],
            'fact_direccion' => [Rule::requiredIf($request->input('fact_tipo_doc') === '6'), 'nullable', 'string', 'max:250'],
            'acepto' => ['accepted'],
        ], [
            'fact_num_doc.regex' => 'Ingresa un DNI de 8 dígitos o un RUC válido de 11 dígitos.',
            'fact_direccion.required' => 'Para factura se necesita la dirección fiscal.',
            'acepto.accepted' => 'Debes aceptar los términos del servicio.',
            'email.unique' => 'Ya existe una cuenta con este correo. Inicia sesión.',
        ]);

        $esPrueba = $v['plan'] === Plan::SLUG_PRUEBA;

        if ($esPrueba && $this->pruebas->documentoUsado($v['fact_tipo_doc'], $v['fact_num_doc'])) {
            return back()->withInput($request->except('password', 'password_confirmation'))->withErrors([
                'fact_num_doc' => 'Ya se usó la prueba gratuita con este DNI/RUC. Elige un plan de pago.',
            ]);
        }

        $user = DB::transaction(function () use ($v, $esPrueba) {
            $user = User::create([
                'name' => $v['name'],
                'email' => mb_strtolower($v['email']),
                'password' => $v['password'],
                'rol' => 'cliente',
                'activo' => true,
            ]);

            if (Role::where('name', 'cliente')->where('guard_name', 'web')->exists()) {
                $user->assignRole('cliente');
            }

            $cuenta = Cuenta::create([
                'owner_user_id' => $user->id,
                'nombre' => $v['fact_nombre'],
                'fact_tipo_doc' => $v['fact_tipo_doc'],
                'fact_num_doc' => $v['fact_num_doc'],
                'fact_nombre' => $v['fact_nombre'],
                'fact_direccion' => $v['fact_direccion'] ?? null,
                'estado' => 'pendiente_pago',
                'prueba_solicitada' => $esPrueba,
            ]);

            $cuenta->usuarios()->attach($user->id, ['rol' => 'dueno']);

            return $user;
        });

        event(new Registered($user));
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('plan_elegido', $v['plan']);

        return redirect()->route('verification.notice');
    }

    public function aviso(Request $request): View|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('app.plan');
        }

        return view('auth.verificar-correo');
    }

    public function verificar(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = $request->user();

        if (! hash_equals((string) $user->getKey(), $id)
            || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            abort(403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        // Se registró con la prueba gratuita: empieza ahora, con el correo ya verificado.
        $cuenta = $user->cuenta();

        if ($cuenta?->prueba_solicitada && $user->rolEnCuenta() === 'dueno') {
            try {
                $this->pruebas->iniciar($cuenta);

                return redirect()->route('app.inicio')->with('ok', 'Correo verificado. Tu prueba gratuita de '.Plan::DIAS_PRUEBA.' días ya está activa.');
            } catch (RuntimeException $e) {
                $cuenta->update(['prueba_solicitada' => false]);

                return redirect()->route('app.plan')->with('error', $e->getMessage().' Elige un plan para continuar.');
            }
        }

        return redirect()->route('app.plan')->with('ok', 'Correo verificado. Ya puedes pagar tu plan.');
    }

    public function reenviar(Request $request): RedirectResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return back()->with('ok', 'Te enviamos un nuevo enlace de verificación.');
    }
}
