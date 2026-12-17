<?php

namespace App\Services\Facturacion;

use App\Jobs\ConsultarTicketSunat;
use App\Models\Comprobante;
use App\Models\Empresa;
use App\Models\SunatOperacion;
use App\Models\User;
use Greenter\Model\Sale\Document;
use Greenter\Model\Summary\Summary;
use Greenter\Model\Summary\SummaryDetail;
use Greenter\Model\Voided\Voided;
use Greenter\Model\Voided\VoidedDetail;
use Greenter\See;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Anulación de comprobantes aceptados (portado y corregido de IziPay: SummaryService).
 *
 * - Facturas y sus notas: comunicación de baja (RA).
 * - Boletas y sus notas: SUNAT no las admite en una RA; se informan en un
 *   resumen diario (RC) con la línea en estado "3" (anulado).
 *
 * Ambas son asíncronas: SUNAT entrega un ticket que se consulta después. El
 * comprobante pasa a "anulado" solo cuando el ticket sale aceptado.
 * Fechas: ReferenceDate = emisión del comprobante; IssueDate = hoy (el nombre
 * RA-/RC-AAAAMMDD-n usa la fecha de hoy).
 */
class AnulacionService
{
    /** Días calendario desde la emisión para anular (plazo de SUNAT). */
    public const PLAZO_DIAS = 7;

    /** Códigos de ticket que significan "aún en proceso". Pueden venir como "0098". */
    private const EN_PROCESO = [98, 99];

    public function __construct(
        private readonly SeeFactory $sees,
        private readonly ComprobanteBuilder $builder,
    ) {}

    /** Motivo por el que no se puede anular, o null si se puede. */
    public function motivoNoAnulable(Comprobante $c): ?string
    {
        return match (true) {
            ! $c->esValido() => 'Solo se anulan comprobantes aceptados por SUNAT.',
            $c->fecha_emision->copy()->startOfDay()->addDays(self::PLAZO_DIAS)->lt(today()) => 'Pasó el plazo de '.self::PLAZO_DIAS.' días para anularlo. Emite una nota de crédito.',
            $c->ambiente !== $c->empresa?->ambiente() => 'El comprobante es de beta y la empresa ya emite en producción.',
            $c->anulaciones()->whereIn('estado', SunatOperacion::EN_CURSO)->exists() => 'Ya tiene una anulación en proceso.',
            $c->notas()->whereNotIn('estado', ['rechazado', 'anulado'])->exists() => 'Tiene notas de crédito vigentes: anúlalas primero.',
            default => null,
        };
    }

    public function anular(Comprobante $c, string $motivo, ?User $usuario = null): SunatOperacion
    {
        $motivo = trim($motivo);

        if ($motivo === '') {
            throw new RuntimeException('Indica el motivo de la anulación.');
        }
        if (mb_strlen($motivo) > 100) {
            throw new RuntimeException('El motivo admite como máximo 100 caracteres.');
        }

        $empresa = $c->empresa;
        $tipo = $this->esDeBoleta($c) ? SunatOperacion::RESUMEN : SunatOperacion::BAJA;

        // Bloqueo de la empresa: correlativo de comunicación único y una sola anulación por comprobante.
        $op = DB::transaction(function () use ($c, $empresa, $tipo, $motivo, $usuario) {
            Empresa::query()->whereKey($empresa->id)->lockForUpdate()->first();

            if ($razon = $this->motivoNoAnulable($c->fresh())) {
                throw new RuntimeException($razon);
            }

            return SunatOperacion::create([
                'empresa_id' => $empresa->id, 'comprobante_id' => $c->id, 'user_id' => $usuario?->id,
                'tipo' => $tipo, 'referencia' => $this->siguienteReferencia($empresa, $tipo),
                'ambiente' => $c->ambiente, 'fecha_referencia' => $c->fecha_emision, 'fecha_envio' => today(),
                'motivo' => $motivo, 'estado' => 'pendiente',
            ]);
        });

        return $this->enviar($op);
    }

    /** Consulta el ticket. Si SUNAT sigue procesando, queda "enviado". */
    public function consultar(SunatOperacion $op): SunatOperacion
    {
        if ($op->estado !== 'enviado' || blank($op->ticket)) {
            return $op;
        }

        try {
            $status = $this->sees->make($op->empresa, true)->getStatus($op->ticket);
        } catch (Throwable $e) {
            // Sin respuesta: se vuelve a consultar más tarde.
            $op->forceFill(['consultas' => $op->consultas + 1, 'sunat_descripcion' => 'Sin respuesta de SUNAT: '.mb_substr($e->getMessage(), 0, 300)])->save();

            return $op;
        }

        $op->consultas++;

        if (in_array((int) $status->getCode(), self::EN_PROCESO, true) && $status->getCdrResponse() === null) {
            $op->forceFill(['sunat_codigo' => (string) $status->getCode(), 'sunat_descripcion' => 'SUNAT aún está procesando el ticket.'])->save();

            return $op;
        }

        if (! $status->isSuccess() || $status->getCdrResponse() === null) {
            $error = $status->getError();

            return $this->resolver($op, 'rechazado', (string) ($error?->getCode() ?? $status->getCode()),
                (string) ($error?->getMessage() ?? 'SUNAT no devolvió la constancia de la anulación.'));
        }

        $cdr = $status->getCdrResponse();

        if (filled($zip = $status->getCdrZip())) {
            $ruta = $this->directorio($op).'/R-'.$op->empresa->ruc.'-'.$op->referencia.'.zip';
            Storage::disk(EnvioSunat::DISK)->put($ruta, $zip);
            $op->cdr_path = $ruta;
        }

        $estado = RespuestaSunat::estado($cdr->getCode());

        return $this->resolver($op, $estado === 'error' ? 'rechazado' : $estado, (string) $cdr->getCode(), (string) $cdr->getDescription());
    }

    private function enviar(SunatOperacion $op): SunatOperacion
    {
        $c = $op->comprobante;

        try {
            $see = $this->sees->make($op->empresa, true);
            $documento = $op->tipo === SunatOperacion::BAJA ? $this->baja($op, $c) : $this->resumen($op, $c);
            $resultado = $see->send($documento);
        } catch (Throwable $e) {
            Log::warning('SUNAT: fallo al enviar la anulación', ['operacion' => $op->id, 'error' => $e->getMessage()]);

            return $this->resolver($op, 'error', 'RED', 'No se pudo enviar la anulación: '.$e->getMessage());
        }

        $this->guardarXml($see, $op);

        if ($resultado === null || ! $resultado->isSuccess() || blank($resultado->getTicket())) {
            $error = $resultado?->getError();
            $codigo = (string) ($error?->getCode() ?? '');

            return $this->resolver($op, RespuestaSunat::estado($codigo) === 'rechazado' ? 'rechazado' : 'error',
                $codigo ?: 'SUNAT', (string) ($error?->getMessage() ?? 'SUNAT no devolvió un ticket.'));
        }

        $op->forceFill(['estado' => 'enviado', 'ticket' => $resultado->getTicket()])->save();

        // SUNAT suele responder en segundos: se consulta de una vez y, si sigue en proceso, por la cola.
        $op = $this->consultar($op);

        if ($op->estado === 'enviado') {
            ConsultarTicketSunat::dispatch($op->id)->delay(now()->addSeconds(30));
        }

        return $op;
    }

    private function resolver(SunatOperacion $op, string $estado, string $codigo, string $descripcion): SunatOperacion
    {
        DB::transaction(function () use ($op, $estado, $codigo, $descripcion) {
            $op->forceFill([
                'estado' => $estado, 'sunat_codigo' => mb_substr($codigo, 0, 10),
                'sunat_descripcion' => mb_substr($descripcion, 0, 2000), 'resuelto_at' => now(),
            ])->save();

            if (in_array($estado, Comprobante::VALIDOS, true)) {
                $op->comprobante->forceFill(['estado' => 'anulado'])->save();
            }
        });

        return $op;
    }

    private function baja(SunatOperacion $op, Comprobante $c): Voided
    {
        return (new Voided)
            ->setCorrelativo($this->correlativo($op))
            ->setFecGeneracion($c->fecha_emision->toDateTime())
            ->setFecComunicacion(now()->toDateTime())
            ->setCompany($this->builder->emisor($op->empresa))
            ->setDetails([(new VoidedDetail)
                ->setTipoDoc($c->tipo_doc)
                ->setSerie($c->serie)
                ->setCorrelativo((string) $c->numero)
                ->setDesMotivoBaja($op->motivo)]);
    }

    private function resumen(SunatOperacion $op, Comprobante $c): Summary
    {
        $detalle = (new SummaryDetail)
            ->setTipoDoc($c->tipo_doc)
            ->setSerieNro($c->serie.'-'.$c->numero)
            ->setClienteTipo($c->cli_tipo_doc === '0' ? '0' : $c->cli_tipo_doc)
            ->setClienteNro($c->cli_tipo_doc === '0' ? '-' : $c->cli_num_doc)
            ->setEstado('3')
            ->setTotal($c->total)
            ->setMtoOperGravadas($c->op_gravadas)
            ->setMtoOperExoneradas($c->op_exoneradas)
            ->setMtoOperInafectas($c->op_inafectas)
            ->setMtoOtrosCargos(0)
            ->setMtoIGV($c->igv)
            ->setPorcentajeIgv($c->tasaIgv() ?? CalculoVenta::TASA_GENERAL);

        if ($c->tipo_doc === '07' && ($af = $c->afectado)) {
            $detalle->setDocReferencia((new Document)->setTipoDoc($af->tipo_doc)->setNroDoc($af->serie.'-'.$af->numero));
        }

        return (new Summary)
            ->setCorrelativo($this->correlativo($op))
            ->setFecGeneracion($c->fecha_emision->toDateTime())
            ->setFecResumen(now()->toDateTime())
            ->setMoneda($c->moneda)
            ->setCompany($this->builder->emisor($op->empresa))
            ->setDetails([$detalle]);
    }

    /** Boletas y notas que modifican boletas van por resumen diario. */
    private function esDeBoleta(Comprobante $c): bool
    {
        return $c->tipo_doc === '03' || ($c->tipo_doc === '07' && $c->afectado?->tipo_doc === '03');
    }

    private function siguienteReferencia(Empresa $empresa, string $tipo): string
    {
        $prefijo = $tipo.'-'.today()->format('Ymd').'-';

        $ultimo = SunatOperacion::query()
            ->where('empresa_id', $empresa->id)->where('ambiente', $empresa->ambiente())
            ->where('referencia', 'like', $prefijo.'%')
            ->pluck('referencia')
            ->map(fn ($r) => (int) substr($r, strlen($prefijo)))
            ->max();

        return $prefijo.(((int) $ultimo) + 1);
    }

    private function correlativo(SunatOperacion $op): string
    {
        return substr($op->referencia, strrpos($op->referencia, '-') + 1);
    }

    private function guardarXml(See $see, SunatOperacion $op): void
    {
        try {
            if (filled($xml = $see->getFactory()->getLastXml())) {
                $ruta = $this->directorio($op).'/'.$op->empresa->ruc.'-'.$op->referencia.'.xml';
                Storage::disk(EnvioSunat::DISK)->put($ruta, $xml);
                $op->forceFill(['xml_path' => $ruta])->save();
            }
        } catch (Throwable $e) {
            Log::warning('SUNAT: no se pudo guardar el XML de la anulación', ['operacion' => $op->id, 'error' => $e->getMessage()]);
        }
    }

    private function directorio(SunatOperacion $op): string
    {
        return 'facturacion/'.$op->empresa_id.'/'.$op->ambiente.'/anulaciones';
    }
}
