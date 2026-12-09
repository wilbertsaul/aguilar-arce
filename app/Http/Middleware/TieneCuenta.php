<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * /app: el usuario debe pertenecer a una cuenta de facturación activa (no
 * suspendida por el admin) y tener su usuario habilitado.
 */
class TieneCuenta
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->activo === false) {
            return redirect()->route('cliente.login')->with('error', 'Tu usuario está deshabilitado.');
        }

        $cuenta = $user->cuenta();

        if (! $cuenta) {
            return redirect()->route('planes')->with('error', 'Elige un plan de facturación para crear tu cuenta.');
        }

        $request->attributes->set('cuenta', $cuenta);

        return $next($request);
    }
}
