<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Logo de una empresa que el usuario puede ver (está en el disco privado). */
class EmpresaLogoController extends Controller
{
    public function __invoke(Request $request, int $empresa): Response
    {
        $logo = $request->user()->empresasAccesibles()->findOrFail($empresa)->logo();
        abort_unless($logo, 404);

        return response($logo, 200, [
            'Content-Type' => 'image/png',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
