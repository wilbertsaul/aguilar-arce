<?php

namespace App\Services\Pos;

use App\Models\Cotizacion;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cotizaciones: mismos precios, presentaciones, precio por mayor y topes de
 * descuento que la venta. No reservan stock ni emiten nada.
 */
class CotizacionService
{
    public const DIAS_VIGENCIA = 7;

    public function __construct(private readonly VentaService $ventas) {}

    public function crear(Empresa $empresa, User $user, array $d): Cotizacion
    {
        if (! $empresa->tienePos() || ! $user->puede('vender', $empresa)) {
            throw ValidationException::withMessages(['cotizacion' => 'Tu usuario no puede cotizar en esta empresa.']);
        }

        $dias = (int) ($d['dias'] ?? self::DIAS_VIGENCIA);
        if ($dias < 1 || $dias > 90) {
            throw ValidationException::withMessages(['dias' => 'La vigencia va de 1 a 90 días.']);
        }

        [$lineas, $subtotal, $descuento] = $this->ventas->lineas($empresa, $user, $d + ['revisar_stock' => false]);
        $c = $d['cliente'] ?? [];
        $tipo = (string) ($c['tipo_doc'] ?? '0');
        $sinCliente = $tipo === '0' || blank($c['num_doc'] ?? null);
        $telefono = preg_replace('/\D/', '', (string) ($c['telefono'] ?? '')) ?: null;

        return DB::transaction(function () use ($empresa, $user, $d, $lineas, $subtotal, $descuento, $c, $tipo, $sinCliente, $dias, $telefono) {
            Empresa::whereKey($empresa->id)->lockForUpdate()->first();

            $cot = Cotizacion::create([
                'empresa_id' => $empresa->id, 'user_id' => $user->id,
                'numero' => (int) Cotizacion::where('empresa_id', $empresa->id)->max('numero') + 1,
                'cli_tipo_doc' => $sinCliente ? '0' : $tipo,
                'cli_num_doc' => $sinCliente ? '-' : mb_substr(strtoupper(trim((string) $c['num_doc'])), 0, 15),
                'cli_nombre' => $sinCliente && blank($c['nombre'] ?? null) ? 'CLIENTES VARIOS' : mb_substr(mb_strtoupper(trim((string) ($c['nombre'] ?? ''))), 0, 250),
                'cli_telefono' => $telefono ? mb_substr($telefono, 0, 20) : null,
                'vence' => today()->addDays($dias), 'estado' => 'vigente',
                'subtotal' => $subtotal, 'descuento' => $descuento,
                'total' => round(array_sum(array_column($lineas, 'total')), 2),
                'observacion' => filled($d['observacion'] ?? null) ? mb_substr(trim($d['observacion']), 0, 500) : null,
            ]);

            foreach ($lineas as $l) {
                $cot->items()->create([
                    'producto_id' => $l['producto_id'], 'presentacion_id' => $l['presentacion_id'], 'descripcion' => $l['descripcion'],
                    'unidad' => $l['unidad'], 'cantidad' => $l['cantidad'], 'precio_lista' => $l['precio_lista'],
                    'descuento' => $l['descuento'], 'precio_unitario' => $l['precio_unitario'], 'total' => $l['total'],
                ]);
            }

            return $cot;
        });
    }

    public function anular(Cotizacion $c, User $user): void
    {
        if (! $user->puede('vender', $c->empresa) || ($c->user_id !== $user->id && ! $user->puede('administrar_pos', $c->empresa))) {
            throw ValidationException::withMessages(['cotizacion' => 'Solo quien la hizo o un administrador puede anularla.']);
        }
        if ($c->estado !== 'vigente') {
            throw ValidationException::withMessages(['cotizacion' => 'Solo se anula una cotización vigente.']);
        }
        $c->update(['estado' => 'anulada']);
    }

    /**
     * Líneas cuyo precio de catálogo cambió desde que se cotizó (se cobra lo
     * cotizado mientras esté vigente; esto solo avisa).
     *
     * @return list<string>
     */
    public function preciosCambiados(Cotizacion $c): array
    {
        $c->loadMissing('items.producto.preciosMayor', 'items.producto.presentaciones');
        $avisos = [];
        foreach ($c->items as $i) {
            $p = $i->producto;
            if (! $p || ! $p->activo) {
                $avisos[] = "{$i->descripcion}: ya no está a la venta.";

                continue;
            }
            $actual = $i->presentacion_id ? $p->presentaciones->firstWhere('id', $i->presentacion_id)?->precio : $p->precioPara($i->cantidad);
            if ($actual !== null && abs($actual - $i->precio_lista) > 0.0001) {
                $avisos[] = "{$i->descripcion}: cotizado a ".number_format($i->precio_lista, 2).', hoy cuesta '.number_format($actual, 2).'.';
            }
        }

        return $avisos;
    }
}
