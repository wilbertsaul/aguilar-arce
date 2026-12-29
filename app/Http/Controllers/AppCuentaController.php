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
        // El plan y los pagos son de la cuenta, no de una empresa.
        abort_if($request->user()->limitadoPorEmpresa(), 403, 'El plan lo administra el dueño de la cuenta.');

        return view('app.plan', ['cuenta' => $request->attributes->get('cuenta')]);
    }

    public function empresas(Request $request): View
    {
        $user = $request->user();
        abort_if($user->limitadoPorEmpresa() && $user->idsConPermiso('ver_config') === [], 403, 'Tu usuario no administra empresas.');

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
        $user = $request->user();
        abort_if($user->limitadoPorEmpresa() && $user->idsConPermiso('equipo') === [], 403, 'Tu usuario no administra el equipo.');

        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'cuenta.equipo', 'titulo' => 'Equipo']);
    }

    public function compras(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'compras.lista', 'titulo' => 'Compras']);
    }

    public function ssco(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'compras.ssco', 'titulo' => 'Lista SSCO']);
    }

    public function pos(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'pos.vender', 'titulo' => 'Punto de venta']);
    }

    public function posCaja(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'pos.caja', 'titulo' => 'Caja']);
    }

    public function posVentas(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'pos.ventas', 'titulo' => 'Ventas del punto de venta']);
    }

    public function posCotizaciones(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'pos.cotizaciones', 'titulo' => 'Cotizaciones']);
    }

    public function posCreditos(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'pos.creditos', 'titulo' => 'Ventas al crédito']);
    }

    public function posReportes(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'pos.reportes', 'titulo' => 'Reportes de ventas']);
    }

    public function posAlmacen(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'pos.almacen', 'titulo' => 'Almacén']);
    }

    public function anulaciones(Request $request): View
    {
        return view('app.catalogo', ['cuenta' => $request->attributes->get('cuenta'), 'componente' => 'ventas.anulaciones', 'titulo' => 'Anulaciones']);
    }

    public function empresa(Request $request, int $empresa): View
    {
        // Solo empresas que el usuario puede ver: cualquier otra recibe 404.
        $empresa = $request->user()->empresasAccesibles()->findOrFail($empresa);
        abort_unless($request->user()->puede('ver_config', $empresa), 403, 'Tu usuario no puede ver la configuración.');

        return view('app.empresa', ['cuenta' => $request->attributes->get('cuenta'), 'empresa' => $empresa]);
    }
}
