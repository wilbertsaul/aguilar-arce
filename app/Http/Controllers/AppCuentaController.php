<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/** Páginas de /app; el contenido interactivo vive en componentes Livewire. */
class AppCuentaController extends Controller
{
    public function inicio(Request $request): View
    {
        return view('app.inicio', ['cuenta' => $request->attributes->get('cuenta')]);
    }

    public function plan(Request $request): View
    {
        return view('app.plan', ['cuenta' => $request->attributes->get('cuenta')]);
    }

    public function empresas(Request $request): View
    {
        return view('app.empresas', ['cuenta' => $request->attributes->get('cuenta')]);
    }

    public function ventas(Request $request): View
    {
        return view('app.ventas', ['cuenta' => $request->attributes->get('cuenta')]);
    }

    public function nuevaVenta(Request $request): View
    {
        return view('app.venta-nueva', ['cuenta' => $request->attributes->get('cuenta')]);
    }

    public function clientes(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'catalogo.clientes', 'titulo' => 'Clientes']);
    }

    public function productos(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'catalogo.productos', 'titulo' => 'Productos']);
    }

    public function equipo(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'cuenta.equipo', 'titulo' => 'Equipo']);
    }

    public function compras(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'compras.lista', 'titulo' => 'Compras']);
    }

    public function anulaciones(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'ventas.anulaciones', 'titulo' => 'Anulaciones']);
    }

    public function empresa(Request $request, int $empresa): View
    {
        $cuenta = $request->attributes->get('cuenta');

        // Solo empresas de la cuenta del usuario: otra cuenta recibe 404.
        return view('app.empresa', [
            'cuenta' => $cuenta,
            'empresa' => $cuenta->empresas()->findOrFail($empresa),
        ]);
    }
}
