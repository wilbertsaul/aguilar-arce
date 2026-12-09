<?php

namespace App\Http\Controllers;

use App\Jobs\ListarPropuestaRce;
use App\Models\Lote;
use App\Models\SireCredencial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class LoteController extends Controller
{
    public function index(Request $request)
    {
        $lotes = Lote::where('user_id', $request->user()->id)
            ->whereNull('empresa_id')
            ->latest()
            ->paginate(15);

        return view('pages.lote.index', compact('lotes'));
    }

    public function storeCredenciales(Request $request)
    {
        $user = $request->user();

        $existente = SireCredencial::where('user_id', $user->id)
            ->where('ruc', $request->ruc)
            ->first();

        $v = Validator::make($request->all(), [
            'ruc' => ['required', 'digits:11'],
            'sol_usuario' => ['required', 'string', 'max:50'],
            'sol_clave' => [$existente ? 'nullable' : 'required', 'string', 'max:100'],
            'sol_principal_usuario' => ['nullable', 'required_with:sol_principal_clave', 'string', 'max:50'],
            'sol_principal_clave' => ['nullable', 'required_with:sol_principal_usuario', 'string', 'max:100'],
            'client_id' => ['required', 'string', 'max:200'],
            'client_secret' => [$existente ? 'nullable' : 'required', 'string', 'max:200'],
        ]);

        if ($v->fails()) {
            return response()->json(['ok' => false, 'errores' => $v->errors()], 422);
        }

        $atributos = [
            'sol_usuario' => $request->sol_usuario,
            'client_id' => $request->client_id,
            'verificado_at' => null,
        ];

        // Si se deja una clave en blanco, se conserva la ya guardada.
        if ($request->filled('sol_clave')) {
            $atributos['sol_clave'] = $request->sol_clave;
        } elseif ($existente) {
            $atributos['sol_clave'] = $existente->sol_clave;
        }

        if ($request->filled('client_secret')) {
            $atributos['client_secret'] = $request->client_secret;
        } elseif ($existente) {
            $atributos['client_secret'] = $existente->client_secret;
        }

        // Usuario principal (opcional; si se deja vacío no se toca).
        if ($request->filled('sol_principal_usuario')) {
            $atributos['sol_principal_usuario'] = $request->sol_principal_usuario;
            $atributos['sol_principal_clave'] = $request->sol_principal_clave;
        }

        SireCredencial::updateOrCreate(
            ['user_id' => $user->id, 'ruc' => $request->ruc],
            $atributos
        );

        return response()->json(['ok' => true, 'mensaje' => 'Credenciales guardadas.']);
    }

    public function iniciar(Request $request)
    {
        $user = $request->user();

        $v = Validator::make($request->all(), [
            'periodo' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'ruc' => ['nullable', 'digits:11'],
            'credencial_id' => ['nullable', 'integer'],
        ]);

        if ($v->fails()) {
            return response()->json(['ok' => false, 'errores' => $v->errors()], 422);
        }

        $cred = null;

        if ($request->filled('credencial_id')) {
            $cred = SireCredencial::where('user_id', $user->id)
                ->where('id', $request->credencial_id)
                ->first();
        } elseif ($request->filled('ruc')) {
            $cred = SireCredencial::where('user_id', $user->id)
                ->where('ruc', $request->ruc)
                ->first();
        } else {
            $creds = SireCredencial::where('user_id', $user->id)->get();
            if ($creds->count() === 1) {
                $cred = $creds->first();
            } elseif ($creds->count() > 1) {
                return response()->json([
                    'ok' => false,
                    'mensaje' => 'Selecciona la empresa (RUC) para la descarga.',
                ], 422);
            }
        }

        if (! $cred) {
            return response()->json([
                'ok' => false,
                'mensaje' => 'Configura primero las credenciales SIRE en la sección de arriba.',
            ], 422);
        }

        $ruc = $cred->ruc;

        $periodo = str_replace('-', '', $request->periodo);

        if ($periodo > now()->format('Ym')) {
            return response()->json(['ok' => false, 'mensaje' => 'El período no puede ser futuro.'], 422);
        }

        // Evitar lotes duplicados en estado activo para el mismo período.
        $existe = Lote::where('user_id', $user->id)
            ->whereNull('empresa_id')
            ->where('ruc', $ruc)
            ->where('periodo', $periodo)
            ->whereIn('estado', ['pendiente', 'listando', 'descargando', 'empaquetando'])
            ->exists();

        if ($existe) {
            return response()->json(['ok' => false, 'mensaje' => 'Ya hay un lote en proceso para ese período.'], 409);
        }

        $lote = Lote::create([
            'user_id' => $user->id,
            'ruc' => $ruc,
            'periodo' => $periodo,
            'tipo_libro' => 'rce',
            'estado' => 'pendiente',
        ]);

        ListarPropuestaRce::dispatch($lote->id);

        return response()->json(['ok' => true, 'lote_id' => $lote->id, 'ruc' => $ruc]);
    }

    public function estado(Request $request, Lote $lote): JsonResponse
    {
        // Los lotes de Compras (por empresa) se ven solo desde /app/compras.
        abort_unless($lote->user_id === $request->user()->id && ! $lote->esCompras(), 403);

        return response()->json([
            'id' => $lote->id,
            'estado' => $lote->estado,
            'total_items' => $lote->total_items,
            'items_ok' => $lote->items_ok,
            'items_error' => $lote->items_error,
            'porcentaje' => $lote->porcentaje(),
            'creditos_cliente' => $lote->creditos_cliente,
            'creditos_jsonpe' => $lote->creditos_jsonpe,
            'zip_disponible' => $lote->zipDisponible(),
            'archivo_nombre' => $lote->archivo_nombre,
            'error' => $lote->error,
        ]);
    }

    public function descargarZip(Request $request, Lote $lote)
    {
        // Los lotes de Compras (por empresa) se ven solo desde /app/compras.
        abort_unless($lote->user_id === $request->user()->id && ! $lote->esCompras(), 403);
        abort_unless($lote->zipDisponible(), 404);

        $ruta = Storage::disk('local')->path($lote->archivo_path);

        return response()->streamDownload(function () use ($ruta) {
            readfile($ruta);
        }, $lote->archivo_nombre ?: "lote-{$lote->periodo}.zip", [
            'Content-Type' => 'application/zip',
        ]);
    }
}