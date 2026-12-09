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
}
