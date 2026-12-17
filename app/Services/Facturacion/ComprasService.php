<?php

namespace App\Services\Facturacion;

use App\Jobs\DescargarComprobanteLote;
use App\Jobs\ListarPropuestaRce;
use App\Models\Empresa;
use App\Models\Lote;
use App\Models\LoteItem;
use App\Models\User;
use App\Services\CupoService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Compras (comprobantes recibidos) por empresa y periodo: lista la propuesta
 * RCE de SIRE (gratis) y descarga XML/CDR con json.pe, uno a uno o todo el
 * periodo si el plan permite lotes. Cada descarga desde json.pe descuenta del
 * cupo mensual de compras; lo que sale de la caché no.
 */
class ComprasService
{
    /** Si un listado quedó colgado (worker caído), se permite volver a pedirlo. */
    public const LISTADO_MAX_MINUTOS = 15;

    public function __construct(private readonly CupoService $cupos) {}

    /** Periodos que se pueden consultar: desde enero de 2023 hasta el mes actual. */
    public function periodoValido(string $periodo): bool
    {
        if (! preg_match('/^(\d{4})(0[1-9]|1[0-2])$/', $periodo)) {
            return false;
        }

        return $periodo >= '202301' && $periodo <= now()->format('Ym');
    }

    public function lote(Empresa $empresa, string $periodo): ?Lote
    {
        return $empresa->lotes()->where('periodo', $periodo)->first();
    }

    /** Motivo por el que la empresa no puede usar Compras; null si puede. */
    public function motivoNoDisponible(Empresa $empresa): ?string
    {
        if ($empresa->usaSolDePrueba() || ! $empresa->tieneSol()) {
            return 'Compras usa tu usuario SOL real de SUNAT. Configúralo en la empresa (el usuario de pruebas MODDATOS no sirve para SIRE).';
        }

        if (! $empresa->tieneApiSunat()) {
            return 'Compras necesita las credenciales de API SUNAT (client ID y client secret). Genéralas en SUNAT Operaciones en Línea y regístralas en la empresa.';
        }

        if ($empresa->cuenta?->estaSuspendida()) {
            return 'Tu cuenta está suspendida.';
        }

        if (! $empresa->cuenta?->suscripcionVigente()) {
            return 'Tu cuenta no tiene un plan vigente.';
        }

        return null;
    }

    public function listando(?Lote $lote): bool
    {
        return $lote !== null && $lote->estado === 'listando'
            && $lote->updated_at?->gt(now()->subMinutes(self::LISTADO_MAX_MINUTOS));
    }

    /** Pide a SIRE la propuesta del periodo (en cola). Devuelve el lote del periodo. */
    public function listar(Empresa $empresa, string $periodo, User $user): Lote
    {
        if (! $this->periodoValido($periodo)) {
            throw new \InvalidArgumentException('Elige un periodo entre enero de 2023 y el mes actual.');
        }

        if ($motivo = $this->motivoNoDisponible($empresa)) {
            throw new \RuntimeException($motivo);
        }

        $lote = DB::transaction(function () use ($empresa, $periodo, $user) {
            Empresa::whereKey($empresa->id)->lockForUpdate()->first();

            $lote = $this->lote($empresa, $periodo) ?? Lote::create([
                'user_id' => $user->id,
                'empresa_id' => $empresa->id,
                'ruc' => $empresa->ruc,
                'periodo' => $periodo,
                'tipo_libro' => 'rce',
                'estado' => 'pendiente',
            ]);

            if ($this->listando($lote)) {
                throw new \RuntimeException('Ya se está consultando este periodo en SIRE. Espera unos segundos.');
            }

            $lote->update(['estado' => 'listando', 'error' => null, 'iniciado_at' => now(), 'finalizado_at' => null]);

            return $lote;
        });

        ListarPropuestaRce::dispatch($lote->id);

        return $lote;
    }

    /** Motivo por el que no se puede descargar ahora; null si se puede. */
    public function motivoNoDescarga(Empresa $empresa): ?string
    {
        if ($motivo = $this->motivoNoDisponible($empresa)) {
            return $motivo;
        }

        if ($this->cupos->disponible($empresa->cuenta, 'compras') < 1) {
            return 'Ya usaste todas las descargas de compras de tu plan este mes.';
        }

        return null;
    }

    /** Encola la descarga de un comprobante. */
    public function descargar(LoteItem $item): void
    {
        $lote = $item->lote;

        if (! $lote?->esCompras()) {
            throw new \RuntimeException('Comprobante no válido.');
        }

        if ($motivo = $this->motivoNoDescarga($lote->empresa)) {
            throw new \RuntimeException($motivo);
        }

        if (! $this->encolar($lote, collect([$item]))) {
            throw new \RuntimeException('Ese comprobante ya está descargado o en cola.');
        }
    }

    /**
     * Encola todo lo pendiente del periodo (planes con descarga por lote). Devuelve
     * cuántos se encolaron.
     */
    public function descargarTodo(Lote $lote): int
    {
        $empresa = $lote->empresa;

        if (! $empresa?->cuenta?->suscripcionVigente()?->plan?->permite_lote) {
            throw new \RuntimeException('La descarga de todo el periodo está disponible desde el plan Intermedio.');
        }

        if ($motivo = $this->motivoNoDescarga($empresa)) {
            throw new \RuntimeException($motivo);
        }

        return $this->encolar($lote, $lote->items()->whereIn('estado', LoteItem::DESCARGABLES)->get());
    }

    /**
     * Encola los comprobantes elegidos del periodo (planes con descarga por lote).
     * Los ids que no son de este lote o que ya están descargados o en cola se
     * ignoran: no se vuelven a pedir ni gastan cupo. $limite: solo los primeros N.
     *
     * @param  list<int|string>  $ids
     */
    public function descargarSeleccion(Lote $lote, array $ids, ?int $limite = null): int
    {
        $empresa = $lote->empresa;

        if (! $empresa?->cuenta?->suscripcionVigente()?->plan?->permite_lote) {
            throw new \RuntimeException('Descargar varios a la vez está disponible desde el plan Intermedio.');
        }

        $items = $lote->items()->whereIn('id', array_map('intval', $ids))
            ->whereIn('estado', LoteItem::DESCARGABLES)
            ->orderBy('fecha_emision')->orderBy('id')
            ->when($limite !== null, fn ($q) => $q->limit(max(0, $limite)))
            ->get();

        // Si todo lo elegido ya está descargado o en cola, no hay nada que cobrar ni avisar.
        if ($items->isEmpty()) {
            return 0;
        }

        if ($motivo = $this->motivoNoDescarga($empresa)) {
            throw new \RuntimeException($motivo);
        }

        return $this->encolar($lote, $items);
    }

    /** Pasa los ítems a "pendiente" (sin pisar los que otro pedido ya encoló) y los manda a la cola. */
    private function encolar(Lote $lote, $items): int
    {
        $encolados = 0;

        foreach ($items as $item) {
            $previo = $item->estado;

            $cambio = LoteItem::whereKey($item->id)
                ->whereIn('estado', LoteItem::DESCARGABLES)
                ->update(['estado' => 'pendiente', 'error' => null]);

            if (! $cambio) {
                continue;
            }

            // Los errores ya contados vuelven a intentarse: se descuentan del total de errores.
            if (in_array($previo, ['error', 'sin_credito'], true) && $lote->items_error > 0) {
                Lote::whereKey($lote->id)->where('items_error', '>', 0)->decrement('items_error');
            }

            DescargarComprobanteLote::dispatch($lote->id, $item->id);
            $encolados++;
        }

        return $encolados;
    }

    public static function nombrePeriodo(string $periodo): string
    {
        return ucfirst(CarbonImmutable::createFromFormat('!Ym', $periodo)->locale('es')->translatedFormat('F Y'));
    }
}
