<?php

namespace App\Http\Controllers;

use App\Models\Cuenta;
use App\Models\Invitacion;
use App\Models\User;
use App\Services\EquipoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * Enlace de invitación al equipo: crear el usuario o iniciar sesión, y aceptar.
 * El token viene en la URL; en la base solo está su hash.
 */
class InvitacionController extends Controller
{
    public function __construct(private readonly EquipoService $equipo) {}

    public function ver(Request $request, string $token): View
    {
        $inv = Invitacion::porToken($token);
        $user = $request->user();
        $motivo = $inv ? $this->equipo->motivoNoAcepta($inv, $user) : 'El enlace de invitación no es válido.';
        $existe = $inv && ! $user && User::where('email', $inv->email)->exists();

        if ($existe) {
            // Tras iniciar sesión vuelve aquí para aceptar.
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return view('auth.invitacion', [
            'token' => $token,
            'invitacion' => $inv,
            'cuenta' => $inv?->cuenta,
            'motivo' => $motivo,
            'usuario' => $user,
            'existe' => $existe,
            'rol' => $inv ? (Cuenta::ROLES[$inv->rol] ?? $inv->rol) : null,
        ]);
    }

    public function aceptar(Request $request, string $token): RedirectResponse
    {
        $inv = Invitacion::porToken($token);
        abort_unless($inv, 404);

        try {
            $this->equipo->aceptar($inv, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['invitacion' => $e->getMessage()]);
        }

        return redirect()->route('app.inicio')->with('ok', 'Te uniste a la cuenta '.$inv->cuenta->nombre.'.');
    }

    /** Invitado sin usuario: lo crea con el correo de la invitación y acepta. */
    public function registrar(Request $request, string $token): RedirectResponse
    {
        $inv = Invitacion::porToken($token);
        abort_unless($inv, 404);

        if ($motivo = $this->equipo->motivoNoAcepta($inv, null)) {
            return back()->withErrors(['invitacion' => $motivo]);
        }
        if (User::where('email', $inv->email)->exists()) {
            return redirect()->route('cliente.login')->with('error', 'Ya tienes un usuario con ese correo: inicia sesión para aceptar.');
        }

        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [], ['name' => 'nombre', 'password' => 'contraseña']);

        try {
            $user = DB::transaction(function () use ($inv, $v) {
                $user = User::create([
                    'name' => $v['name'], 'email' => $inv->email, 'password' => $v['password'],
                    'rol' => 'cliente', 'activo' => true,
                ]);

                if (Role::where('name', 'cliente')->where('guard_name', 'web')->exists()) {
                    $user->assignRole('cliente');
                }

                $this->equipo->aceptar($inv, $user);

                return $user;
            });
        } catch (RuntimeException $e) {
            return back()->withErrors(['invitacion' => $e->getMessage()])->withInput($request->only('name'));
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('app.inicio')->with('ok', 'Bienvenido a la cuenta '.$inv->cuenta->nombre.'.');
    }
}
