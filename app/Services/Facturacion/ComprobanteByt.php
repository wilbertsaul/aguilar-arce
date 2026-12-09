<?php

namespace App\Services\Facturacion;

use App\Models\Empresa;
use App\Models\Pedido;
use App\Models\Serie;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Comprobante de BYT SOLUTION por el cobro de los planes. BYT factura con este
 * mismo sistema: es una cuenta más, con su empresa configurada como cualquier
 * cliente; el admin la elige como emisora y activa la función.
 *
 * Estados del pedido (comprobante_estado): no_aplica | pendiente | emitiendo |
 * emitido | error. Un fallo nunca afecta la activación del plan.
 */
class ComprobanteByt
{
    public const CLAVE_EMPRESA = 'byt.empresa_id';

    public const CLAVE_ACTIVO = 'byt.activo';

    public const CLAVE_DESDE = 'byt.activado_at';

    /** Los errores se reintentan solos durante estos días; después, desde el admin. */
    public const DIAS_REINTENTO = 3;

    public function __construct(private readonly EmisionService $emision) {}

    public function empresa(): ?Empresa
    {
        $id = Setting::get(self::CLAVE_EMPRESA);

        return $id ? Empresa::find((int) $id) : null;
    }

    public function activo(): bool
    {
        return Setting::get(self::CLAVE_ACTIVO) === '1' && $this->motivoNoLista($this->empresa()) === null;
    }

    /** Desde cuándo se emiten solos los comprobantes de los pagos nuevos. */
    public function desde(): ?CarbonImmutable
    {
        $valor = Setting::get(self::CLAVE_DESDE);

        return $valor ? CarbonImmutable::parse($valor) : null;
    }

    /** Qué le falta a la empresa para emitir los comprobantes de BYT; null si está lista. */
    public function motivoNoLista(?Empresa $empresa): ?string
    {
        if (! $empresa) {
            return 'Elige la empresa emisora de BYT SOLUTION.';
        }

        if (! $empresa->listaParaEmitir()) {
            return 'La empresa emisora aún no está lista para emitir (certificado, SOL o domicilio).';
        }

        foreach (['01' => 'factura', '03' => 'boleta'] as $tipo => $nombre) {
            if (! $this->serie($empresa, $tipo)) {
                return "La empresa emisora no tiene una serie de {$nombre} activa en {$empresa->ambiente()}.";
            }
        }

        if (! $empresa->cuenta?->suscripcionVigente() || $empresa->cuenta->estaSuspendida()) {
            return 'La cuenta de la empresa emisora necesita un plan vigente (actívale uno desde Cuentas).';
        }

        if ($empresa->produccion && $empresa->cuenta->enPrueba()) {
            return 'La cuenta de la empresa emisora está en prueba gratuita: actívale un plan de pago.';
        }

        return null;
    }

    public function configurar(?int $empresaId, bool $activo): void
    {
        $empresa = $empresaId ? Empresa::find($empresaId) : null;

        if ($activo && ($motivo = $this->motivoNoLista($empresa))) {
            throw new RuntimeException($motivo);
        }

        $estabaActivo = Setting::get(self::CLAVE_ACTIVO) === '1';

        Setting::set(self::CLAVE_EMPRESA, $empresa?->id ? (string) $empresa->id : null);
        Setting::set(self::CLAVE_ACTIVO, $activo ? '1' : '0');

        if ($activo && ! $estabaActivo) {
            Setting::set(self::CLAVE_DESDE, now()->toIso8601String());
        }
    }

    /** Pedidos pagados sin comprobante. */
    public function pendientes(): Builder
    {
        return Pedido::query()->where('estado', 'pagado')->whereIn('comprobante_estado', ['pendiente', 'error'])->whereNull('comprobante_id');
    }

    /** Los que se emiten solos: pagados desde la activación, o errores recientes. */
    public function automaticos(): Builder
    {
        $desde = $this->desde() ?? now();

        return $this->pendientes()->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('comprobante_estado', 'pendiente')->where('updated_at', '>=', $desde))
            ->orWhere(fn ($w) => $w->where('comprobante_estado', 'error')->where('created_at', '>=', now()->subDays(self::DIAS_REINTENTO))));
    }

    /**
     * Emite el comprobante de un pedido pagado (una sola vez). Devuelve
     * inactivo | omitido | emitido | error.
     */
    public function emitir(Pedido $pedido): string
    {
        if (! $this->activo()) {
            return 'inactivo';
        }

        $tomado = DB::transaction(function () use ($pedido) {
            $fila = Pedido::whereKey($pedido->id)->lockForUpdate()->first();

            if (! $fila || $fila->estado !== 'pagado' || $fila->comprobante_id || ! in_array($fila->comprobante_estado, ['pendiente', 'error'], true)) {
                return false;
            }

            $fila->update(['comprobante_estado' => 'emitiendo']);

            return true;
        });

        if (! $tomado) {
            return 'omitido';
        }

        $pedido->refresh();
        $empresa = $this->empresa();

        try {
            $comprobante = $this->emision->emitir($empresa, $empresa->cuenta->owner, $this->datos($pedido, $empresa));
            $pedido->update(['comprobante_estado' => 'emitido', 'comprobante_id' => $comprobante->id]);

            return 'emitido';
        } catch (Throwable $e) {
            $motivo = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
            $pedido->update([
                'comprobante_estado' => 'error',
                'notas' => mb_substr(trim(($pedido->notas ? $pedido->notas.' | ' : '').'Comprobante BYT: '.$motivo), 0, 500),
            ]);
            Log::warning("Comprobante BYT del pedido #{$pedido->id} falló: {$motivo}");

            return 'error';
        }
    }

    /** Datos de la venta para EmisionService. */
    public function datos(Pedido $pedido, Empresa $empresa): array
    {
        $cuenta = $pedido->cuenta;
        $email = $pedido->user?->email;

        if ($cuenta && filled($cuenta->fact_num_doc)) {
            $esRuc = $cuenta->fact_tipo_doc === '6';
            $tipo = $esRuc ? '01' : '03';
            $cliente = [
                'tipo_doc' => $esRuc ? '6' : '1',
                'num_doc' => $cuenta->fact_num_doc,
                'nombre' => $cuenta->fact_nombre ?: $cuenta->nombre,
                'direccion' => $cuenta->fact_direccion,
                'email' => $email,
            ];
        } else {
            // Planes de descargas: sin datos de facturación, boleta a nombre del usuario.
            $tipo = '03';
            $cliente = ['tipo_doc' => '0', 'num_doc' => '00000000', 'nombre' => $pedido->user?->name ?: 'CLIENTES VARIOS', 'email' => $email];
        }

        $plan = $pedido->plan;
        $sub = $pedido->suscripcion;
        $periodo = $sub?->inicia_at && $sub?->expira_at
            ? ' del '.$sub->expira_at->copy()->subDays($plan?->diasVigencia() ?? 30)->format('d/m/Y').' al '.$sub->expira_at->format('d/m/Y')
            : '';

        return [
            'tipo_doc' => $tipo,
            'serie' => $this->serie($empresa, $tipo),
            'moneda' => 'PEN',
            'forma_pago' => 'contado',
            'observacion' => 'Pago '.$pedido->referencia,
            'cliente' => $cliente,
            'items' => [[
                'descripcion' => mb_substr('Plan '.($plan?->nombre ?? '').' ('.($plan?->periodicidad ?? '').') - BYT SOLUTION'.$periodo, 0, 500),
                'unidad' => 'ZZ',
                'cantidad' => 1,
                'precio_unitario' => (float) $pedido->monto,
                'afectacion' => '10',
            ]],
        ];
    }

    private function serie(Empresa $empresa, string $tipo): ?string
    {
        return Serie::where('empresa_id', $empresa->id)->where('tipo_doc', $tipo)
            ->where('ambiente', $empresa->ambiente())->where('activa', true)
            ->orderBy('serie')->value('serie');
    }
}
