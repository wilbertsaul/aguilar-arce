<?php

namespace App\Services\Facturacion;

use App\Models\ComprobanteItem;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\Plan;
use App\Services\CupoService;
use App\Services\DocumentoLookupService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class EmpresaService
{
    public function __construct(
        private readonly DocumentoLookupService $lookup,
        private readonly CupoService $cupos,
        private readonly SerieService $series,
    ) {}

    /** Dígito verificador del RUC (módulo 11). */
    public static function rucValido(string $ruc): bool
    {
        if (preg_match('/^(10|15|16|17|20)\d{9}$/', $ruc) !== 1) {
            return false;
        }

        $pesos = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
        $suma = 0;
        foreach ($pesos as $i => $p) {
            $suma += (int) $ruc[$i] * $p;
        }
        $dv = 11 - ($suma % 11);
        $dv = $dv === 10 ? 0 : ($dv === 11 ? 1 : $dv);

        return (int) $ruc[10] === $dv;
    }

    public static function rucRegistrado(string $ruc): bool
    {
        return Empresa::withTrashed()->where('ruc', $ruc)->exists();
    }

    /**
     * Consulta el RUC en el padrón (json.pe). Si ya está en la caché compartida
     * no consume cupo; si no, consume 1 consulta DNI/RUC del plan.
     *
     * @return array{ok: bool, mensaje?: string, nombre?: string, datos?: array<string, mixed>}
     */
    public function consultarRuc(Cuenta $cuenta, string $ruc): array
    {
        if (! self::rucValido($ruc)) {
            return ['ok' => false, 'mensaje' => 'El RUC no es válido.'];
        }

        if (self::rucRegistrado($ruc)) {
            return ['ok' => false, 'mensaje' => 'Este RUC ya está registrado en el sistema. Si es tuyo, contáctanos.'];
        }

        if ($registro = $this->lookup->cacheado('RUC', $ruc)) {
            return ['ok' => true, 'nombre' => $registro->nombre, 'datos' => $registro->datos ?? []];
        }

        if (! $this->lookup->isConfigured()) {
            return ['ok' => false, 'mensaje' => 'La consulta de RUC no está disponible; completa los datos a mano.'];
        }

        if (! $this->cupos->consumir($cuenta, 'consultas_doc')) {
            return ['ok' => false, 'mensaje' => 'Agotaste las consultas DNI/RUC de este mes; completa los datos a mano.'];
        }

        $r = $this->lookup->consultarApi('RUC', $ruc, 'facturacion');

        if (! $r['ok']) {
            // Si json.pe no llegó a responder, la consulta no se cobra.
            if (($r['motivo'] ?? null) !== 'no_encontrado') {
                $this->cupos->devolver($cuenta, 'consultas_doc');
            }

            return ['ok' => false, 'mensaje' => ($r['motivo'] ?? null) === 'no_encontrado'
                ? 'El RUC no aparece en el padrón de SUNAT.'
                : 'No se pudo consultar el RUC ahora; completa los datos a mano o inténtalo más tarde.'];
        }

        $guardado = $this->lookup->guardar('RUC', $ruc, $r['nombre'], $r['datos'] ?? []);

        return ['ok' => true, 'nombre' => $guardado->nombre, 'datos' => $guardado->datos ?? []];
    }

    /** Motivo por el que la cuenta no puede agregar empresas, o null si puede. */
    public function motivoNoPuedeCrear(Cuenta $cuenta): ?string
    {
        if ($cuenta->estaSuspendida()) {
            return 'Tu cuenta está suspendida.';
        }

        $vigente = $cuenta->suscripcionVigente();

        if (! $vigente) {
            return 'Necesitas un plan vigente para agregar empresas.';
        }

        $max = (int) $vigente->plan?->max_empresas;

        if ($cuenta->empresas()->count() >= $max) {
            return "Tu plan permite {$max} ".($max === 1 ? 'empresa' : 'empresas').'. Cambia a un plan mayor para agregar más.';
        }

        return null;
    }

    /** Motivo por el que la cuenta no puede usar ese tipo de punto de venta, o null si puede. */
    public function motivoNoPos(Cuenta $cuenta, string $tipo): ?string
    {
        if (! array_key_exists($tipo, Empresa::POS)) {
            return 'Elige un tipo de punto de venta válido.';
        }
        if ($tipo === 'ninguno' || $cuenta->permitePos()) {
            return null;
        }

        $planes = Plan::nombresConPos();

        return $planes === []
            ? 'El punto de venta aún no está incluido en los planes. Por ahora elige «Ninguno»; podrás cambiarlo después.'
            : 'El punto de venta está incluido desde el plan '.$planes[0].'. Con tu plan actual elige «Ninguno».';
    }

    /**
     * Motivo por el que el rubro ya no se puede cambiar, o null. Una vez elegido
     * un rubro (Market, Ferretería u Hotel), queda fijo en cuanto la empresa emite
     * su primer comprobante real (producción). Mientras solo haya pruebas (beta),
     * se puede cambiar. Desde «Ninguno» siempre se puede elegir un rubro.
     */
    public function motivoRubroFijo(Empresa $empresa): ?string
    {
        if (! $empresa->tienePos()) {
            return null;
        }

        return $empresa->comprobantes()->where('ambiente', 'produccion')->exists()
            ? 'El rubro ('.$empresa->posNombre().') ya no se puede cambiar: la empresa emitió comprobantes reales con él.'
            : null;
    }

    /** Cambia el tipo de punto de venta. No borra nada de lo ya registrado. */
    public function cambiarPos(Empresa $empresa, string $tipo): void
    {
        if ($tipo === $empresa->pos_tipo) {
            return;
        }
        if ($motivo = $this->motivoRubroFijo($empresa) ?? $this->motivoNoPos($empresa->cuenta, $tipo)) {
            throw new RuntimeException($motivo);
        }

        $empresa->update(['pos_tipo' => $tipo]);
    }

    /**
     * @param  array<string, mixed>  $datos  ruc, razon_social y, opcionalmente, domicilio, estado SUNAT,
     *                                       pos_tipo (ninguno) y afectacion_defecto (10)
     */
    public function crear(Cuenta $cuenta, array $datos): Empresa
    {
        if ($motivo = $this->motivoNoPuedeCrear($cuenta)) {
            throw new RuntimeException($motivo);
        }

        $ruc = (string) $datos['ruc'];

        if (! self::rucValido($ruc)) {
            throw new RuntimeException('El RUC no es válido.');
        }
        if (self::rucRegistrado($ruc)) {
            throw new RuntimeException('Este RUC ya está registrado en el sistema.');
        }
        $pos = (string) ($datos['pos_tipo'] ?? 'ninguno');
        $afectacion = (string) ($datos['afectacion_defecto'] ?? '10');

        if ($motivo = $this->motivoNoPos($cuenta, $pos)) {
            throw new RuntimeException($motivo);
        }
        if (! array_key_exists($afectacion, ComprobanteItem::AFECTACIONES)) {
            throw new RuntimeException('Elige un régimen de IGV válido.');
        }
        if (filled($datos['sunat_estado'] ?? null) && mb_strtoupper((string) $datos['sunat_estado']) !== 'ACTIVO') {
            throw new RuntimeException('El RUC figura como '.$datos['sunat_estado'].' en SUNAT; no puede emitir comprobantes.');
        }

        return DB::transaction(function () use ($cuenta, $datos, $ruc, $pos, $afectacion) {
            $empresa = $cuenta->empresas()->create([
                'ruc' => $ruc,
                'razon_social' => mb_strtoupper(trim((string) $datos['razon_social'])),
                'nombre_comercial' => $datos['nombre_comercial'] ?? null,
                'pos_tipo' => $pos,
                'afectacion_defecto' => $afectacion,
                'direccion' => $datos['direccion'] ?? null,
                'ubigeo' => $datos['ubigeo'] ?? null,
                'departamento' => $datos['departamento'] ?? null,
                'provincia' => $datos['provincia'] ?? null,
                'distrito' => $datos['distrito'] ?? null,
                'sunat_estado' => $datos['sunat_estado'] ?? null,
                'sunat_condicion' => $datos['sunat_condicion'] ?? null,
                'sunat_verificado_at' => filled($datos['sunat_estado'] ?? null) ? now() : null,
                'cod_establecimiento' => '0000',
            ]);

            $this->series->crearPorDefecto($empresa);

            return $empresa;
        });
    }

    /** Acción explícita del dueño, solo tras una emisión aceptada en beta. */
    public function pasarAProduccion(Empresa $empresa): void
    {
        if (! $empresa->puedePasarAProduccion()) {
            throw new RuntimeException(match (true) {
                $empresa->produccion => 'La empresa ya está en producción.',
                (bool) $empresa->cuenta?->enPrueba() => 'La prueba gratuita solo permite emitir en beta. Elige un plan de pago para pasar a producción.',
                $empresa->certificado_prueba => 'Sube el certificado digital real antes de pasar a producción.',
                $empresa->usaSolDePrueba() => 'Registra tu usuario SOL real antes de pasar a producción (MODDATOS solo sirve en beta).',
                $empresa->beta_aceptado_at === null => 'Primero emite un comprobante en beta y verifica que SUNAT lo acepte.',
                default => 'Completa la configuración de la empresa.',
            });
        }

        $empresa->update(['produccion' => true, 'produccion_at' => now()]);
    }
}
