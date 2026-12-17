<?php

namespace App\Services\Facturacion;

use App\Jobs\EnviarComprobante;
use App\Models\Cliente;
use App\Models\Comprobante;
use App\Models\ComprobanteItem;
use App\Models\Empresa;
use App\Models\Serie;
use App\Models\User;
use App\Services\CupoService;
use App\Services\WhatsApp\Telefono;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra un comprobante y lo deja en cola para enviarlo a SUNAT.
 *
 * Orden (todo en una transacción): validar → consumir 1 cupo de comprobantes
 * del mes → reservar el correlativo → guardar. Si algo falla, no se consume
 * cupo ni número. Un rechazo posterior de SUNAT no devuelve el cupo.
 */
class EmisionService
{
    /** Desde este total la boleta debe identificar al cliente (Reglamento de Comprobantes de Pago). */
    public const BOLETA_TOPE_ANONIMO = 700.0;

    public const MAX_ITEMS = 200;

    public function __construct(
        private readonly CupoService $cupos,
        private readonly SerieService $series,
    ) {}

    /**
     * @param  array<string, mixed>  $d  ver la validación en validar()
     *
     * @throws ValidationException
     */
    public function emitir(Empresa $empresa, User $user, array $d): Comprobante
    {
        [$d, $afectado] = $this->validar($empresa, $user, $d);
        // La nota de crédito usa la tasa con que se emitió el comprobante que modifica.
        $tasa = $afectado?->tasaIgv() ?? $empresa->tasaIgv();
        $totales = CalculoVenta::totales($d['items'], $tasa);

        if ($d['tipo_doc'] === '03' && $d['cliente']['tipo_doc'] === '0' && $d['moneda'] === 'PEN' && $totales['total'] > self::BOLETA_TOPE_ANONIMO) {
            $this->fallar('cliente.num_doc', 'Desde S/ 700 la boleta debe indicar el documento del cliente.');
        }

        if ($afectado) {
            $yaAcreditado = (float) $afectado->notas()->whereNotIn('estado', ['rechazado', 'anulado'])->sum('total');
            if ($totales['total'] > round($afectado->total - $yaAcreditado, 2) + 0.001) {
                $this->fallar('items', 'La nota supera el saldo del comprobante ('.$afectado->simboloMoneda().' '
                    .number_format($afectado->total - $yaAcreditado, 2).').');
            }
        }

        if ($d['forma_pago'] === 'credito') {
            $suma = round(array_sum(array_map(fn ($q) => (float) $q['monto'], $d['cuotas'])), 2);
            if (abs($suma - $totales['total']) > 0.001) {
                $this->fallar('cuotas', 'La suma de las cuotas ('.number_format($suma, 2).') debe ser igual al total ('.number_format($totales['total'], 2).').');
            }
        }

        $comprobante = DB::transaction(function () use ($empresa, $user, $d, $totales, $afectado) {
            if (! $this->cupos->consumir($empresa->cuenta, 'comprobantes')) {
                $this->fallar('cupo', 'No te quedan comprobantes este mes o tu plan no está vigente. Revisa Plan y pagos.');
            }

            $numero = $this->series->siguiente($empresa, $d['serie']);
            $cliente = $this->guardarCliente($empresa, $d['cliente']);

            $c = Comprobante::create([
                'empresa_id' => $empresa->id,
                'cliente_id' => $cliente?->id,
                'user_id' => $user->id,
                'tipo_doc' => $d['tipo_doc'],
                'serie' => $d['serie'],
                'numero' => $numero,
                'ambiente' => $empresa->ambiente(),
                'fecha_emision' => today(),
                'fecha_vencimiento' => $d['fecha_vencimiento'] ?? null,
                'moneda' => $d['moneda'],
                'forma_pago' => $d['forma_pago'],
                'cli_tipo_doc' => $d['cliente']['tipo_doc'],
                'cli_num_doc' => $d['cliente']['num_doc'],
                'cli_nombre' => $d['cliente']['nombre'],
                'cli_direccion' => $d['cliente']['direccion'] ?? null,
                'cli_email' => $d['cliente']['email'] ?? null,
                'cli_telefono' => $d['cliente']['telefono'] ?? null,
                'op_gravadas' => $totales['op_gravadas'],
                'op_exoneradas' => $totales['op_exoneradas'],
                'op_inafectas' => $totales['op_inafectas'],
                'igv' => $totales['igv'],
                'total' => $totales['total'],
                'observacion' => $d['observacion'] ?? null,
                'afectado_id' => $afectado?->id,
                'motivo_codigo' => $afectado ? $d['motivo_codigo'] : null,
                'motivo_descripcion' => $afectado ? (($d['motivo_descripcion'] ?? null) ?: Comprobante::MOTIVOS_NC[$d['motivo_codigo']]) : null,
                'estado' => 'pendiente',
            ]);

            foreach ($d['items'] as $i => $item) {
                $c->items()->create([
                    'orden' => $i + 1,
                    'codigo' => $item['codigo'] ?? null,
                    'descripcion' => trim($item['descripcion']),
                    'unidad' => $item['unidad'],
                    'cantidad' => (float) $item['cantidad'],
                    'precio_unitario' => (float) $item['precio_unitario'],
                    'afectacion' => $item['afectacion'],
                ] + $totales['lineas'][$i]);
            }

            if ($d['forma_pago'] === 'credito') {
                foreach (array_values($d['cuotas']) as $n => $q) {
                    $c->cuotas()->create(['numero' => $n + 1, 'monto' => (float) $q['monto'], 'fecha_pago' => $q['fecha_pago']]);
                }
            }

            return $c;
        });

        EnviarComprobante::dispatch($comprobante->id)->afterCommit();

        return $comprobante;
    }

    /**
     * @return array{0: array<string, mixed>, 1: Comprobante|null}
     */
    private function validar(Empresa $empresa, User $user, array $d): array
    {
        $permiso = ($d['tipo_doc'] ?? null) === '07' ? 'anular' : 'emitir';

        if (! $user->puede($permiso, $empresa)) {
            $this->fallar('empresa', 'Tu usuario no puede emitir comprobantes en esta empresa.');
        }

        if (! $empresa->listaParaEmitir()) {
            $this->fallar('empresa', 'La empresa aún no está lista para emitir. Completa su configuración.');
        }

        // Defensa adicional: la prueba gratuita nunca emite con validez tributaria.
        if ($empresa->produccion && $empresa->cuenta?->enPrueba()) {
            $this->fallar('empresa', 'La prueba gratuita solo permite emitir en beta. Elige un plan de pago.');
        }

        $v = validator($d, [
            'tipo_doc' => ['required', 'in:01,03,07'],
            'serie' => ['required', 'string', 'size:4'],
            'moneda' => ['required', 'in:PEN,USD'],
            'forma_pago' => ['required', 'in:contado,credito'],
            'fecha_vencimiento' => ['nullable', 'date', 'after_or_equal:today'],
            'observacion' => ['nullable', 'string', 'max:500'],
            'cliente' => ['required', 'array'],
            'cliente.tipo_doc' => ['required', 'in:0,1,4,6,7'],
            'cliente.num_doc' => ['required', 'string', 'max:15'],
            'cliente.nombre' => ['required', 'string', 'max:250'],
            'cliente.direccion' => ['nullable', 'string', 'max:250'],
            'cliente.email' => ['nullable', 'email', 'max:150'],
            'cliente.telefono' => ['nullable', 'string', 'max:20'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.descripcion' => ['required', 'string', 'max:500'],
            'items.*.codigo' => ['nullable', 'string', 'max:30'],
            'items.*.unidad' => ['required', 'in:'.implode(',', array_keys(ComprobanteItem::UNIDADES))],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'items.*.precio_unitario' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'items.*.afectacion' => ['required', 'in:10,20,30'],
            'cuotas' => ['array', 'max:24'],
            'cuotas.*.monto' => ['required', 'numeric', 'gt:0'],
            'cuotas.*.fecha_pago' => ['required', 'date', 'after:today'],
            'afectado_id' => ['nullable', 'integer'],
            'motivo_codigo' => ['nullable', 'in:'.implode(',', array_keys(Comprobante::MOTIVOS_NC))],
            'motivo_descripcion' => ['nullable', 'string', 'max:250'],
        ], [
            'items.required' => 'Agrega al menos un ítem.',
            'items.*.descripcion.required' => 'Cada ítem necesita una descripción.',
            'items.*.cantidad.gt' => 'La cantidad debe ser mayor que cero.',
            'items.*.precio_unitario.gt' => 'El precio debe ser mayor que cero.',
            'cuotas.*.fecha_pago.after' => 'Las cuotas deben vencer después de hoy.',
        ])->validate();

        $v['cliente']['num_doc'] = strtoupper(trim($v['cliente']['num_doc']));
        $v['cliente']['nombre'] = mb_strtoupper(trim($v['cliente']['nombre']));

        // Celular para WhatsApp: se guarda normalizado (con código de país).
        if (filled($v['cliente']['telefono'] ?? null)) {
            $v['cliente']['telefono'] = Telefono::normalizar($v['cliente']['telefono'])
                ?? $this->fallar('cliente.telefono', 'El celular del cliente no es válido.');
        } else {
            $v['cliente']['telefono'] = null;
        }
        $v['cuotas'] = $v['forma_pago'] === 'credito' ? array_values($v['cuotas'] ?? []) : [];
        $v['items'] = array_values($v['items']);

        $serie = Serie::where('empresa_id', $empresa->id)->where('serie', strtoupper($v['serie']))
            ->where('ambiente', $empresa->ambiente())->where('activa', true)->first();

        if (! $serie || $serie->tipo_doc !== $v['tipo_doc']) {
            $this->fallar('serie', 'La serie no está activa para este tipo de comprobante.');
        }
        $v['serie'] = $serie->serie;

        $afectado = null;

        if ($v['tipo_doc'] === '07') {
            $afectado = Comprobante::where('empresa_id', $empresa->id)->whereKey($v['afectado_id'] ?? 0)->first();

            if (! $afectado || ! in_array($afectado->tipo_doc, ['01', '03'], true)) {
                $this->fallar('afectado_id', 'Elige la factura o boleta que modifica la nota.');
            }
            if (! $afectado->esValido()) {
                $this->fallar('afectado_id', 'Solo se emiten notas de crédito de comprobantes aceptados por SUNAT.');
            }
            if ($afectado->ambiente !== $empresa->ambiente()) {
                $this->fallar('afectado_id', 'El comprobante es de otro ambiente (beta/producción).');
            }
            if (blank($v['motivo_codigo'] ?? null)) {
                $this->fallar('motivo_codigo', 'Elige el motivo de la nota de crédito.');
            }
            // La serie de la nota empieza con la misma letra que el comprobante (F con factura, B con boleta).
            if ($v['serie'][0] !== $afectado->serie[0]) {
                $this->fallar('serie', 'Para una '.mb_strtolower($afectado->tipoNombre()).' usa una serie que empiece con '.$afectado->serie[0].'.');
            }

            // El cliente y la moneda son los del comprobante; los motivos totales repiten sus ítems.
            $v['cliente'] = [
                'tipo_doc' => $afectado->cli_tipo_doc, 'num_doc' => $afectado->cli_num_doc, 'nombre' => $afectado->cli_nombre,
                'direccion' => $afectado->cli_direccion, 'email' => $afectado->cli_email, 'telefono' => $afectado->cli_telefono,
            ];
            $v['moneda'] = $afectado->moneda;
            $v['forma_pago'] = 'contado';
            $v['cuotas'] = [];

            if (in_array($v['motivo_codigo'], Comprobante::MOTIVOS_TOTALES, true)) {
                $v['items'] = $afectado->items->map(fn ($i) => [
                    'codigo' => $i->codigo, 'descripcion' => $i->descripcion, 'unidad' => $i->unidad,
                    'cantidad' => $i->cantidad, 'precio_unitario' => $i->precio_unitario, 'afectacion' => $i->afectacion,
                ])->all();
            }
        } else {
            $this->validarCliente($v['tipo_doc'], $v['cliente']);

            if ($v['tipo_doc'] === '03') {
                $v['forma_pago'] = 'contado';
                $v['cuotas'] = [];
            } elseif ($v['forma_pago'] === 'credito' && $v['cuotas'] === []) {
                $this->fallar('cuotas', 'Una factura al crédito necesita al menos una cuota.');
            }
        }

        return [$v, $afectado];
    }

    private function validarCliente(string $tipoDoc, array $cliente): void
    {
        $num = $cliente['num_doc'];

        if ($tipoDoc === '01') {
            if ($cliente['tipo_doc'] !== '6' || ! EmpresaService::rucValido($num)) {
                $this->fallar('cliente.num_doc', 'La factura necesita el RUC válido del cliente.');
            }

            return;
        }

        $ok = match ($cliente['tipo_doc']) {
            '1' => preg_match('/^\d{8}$/', $num) === 1,
            '6' => EmpresaService::rucValido($num),
            '4', '7' => preg_match('/^[A-Z0-9]{4,15}$/', $num) === 1,
            '0' => true,
            default => false,
        };

        if (! $ok) {
            $this->fallar('cliente.num_doc', 'El número de documento del cliente no es válido.');
        }
    }

    private function guardarCliente(Empresa $empresa, array $cliente): ?Cliente
    {
        if ($cliente['tipo_doc'] === '0') {
            return null;
        }

        return Cliente::updateOrCreate(
            ['empresa_id' => $empresa->id, 'tipo_doc' => $cliente['tipo_doc'], 'num_doc' => $cliente['num_doc']],
            array_filter([
                'nombre' => $cliente['nombre'],
                'direccion' => $cliente['direccion'] ?? null,
                'email' => $cliente['email'] ?? null,
                'telefono' => $cliente['telefono'] ?? null,
            ], fn ($x) => filled($x)),
        );
    }

    private function fallar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
