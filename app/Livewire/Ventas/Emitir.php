<?php

namespace App\Livewire\Ventas;

use App\Livewire\Catalogo\Productos;
use App\Livewire\Empresas\Concerns\ResuelveCuenta;
use App\Models\Cliente;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\Producto;
use App\Services\CupoService;
use App\Services\Facturacion\CalculoVenta;
use App\Services\Facturacion\ConsultaDocumento;
use App\Services\Facturacion\EmisionService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Formulario para emitir factura, boleta o nota de crédito. */
class Emitir extends Component
{
    use ResuelveCuenta;

    public ?int $empresaId = null;

    public string $tipo_doc = '03';

    public string $serie = '';

    public string $moneda = 'PEN';

    public string $forma_pago = 'contado';

    public ?string $fecha_vencimiento = null;

    public string $observacion = '';

    /** @var array{tipo_doc: string, num_doc: string, nombre: string, direccion: string, email: string, telefono: string} */
    public array $cliente = ['tipo_doc' => '1', 'num_doc' => '', 'nombre' => '', 'direccion' => '', 'email' => '', 'telefono' => ''];

    public array $items = [];

    public array $cuotas = [];

    /** Comprobante que modifica la nota; solo lo fija el servidor (desde Ventas). */
    #[Locked]
    public ?int $afectado_id = null;

    public string $motivo_codigo = '01';

    public string $motivo_descripcion = '';

    public ?string $aviso = null;

    public function mount(Cuenta $cuenta): void
    {
        abort_unless($cuenta->id === $this->cuenta()->id, 403);

        $empresas = $this->empresasListas();
        $pedida = (int) request()->query('empresa');
        $this->empresaId = $empresas->firstWhere('id', $pedida)?->id ?? $empresas->first()?->id;

        if (request()->filled('tipo') && in_array(request()->query('tipo'), ['01', '03'], true)) {
            $this->tipo_doc = request()->query('tipo');
        }

        if ($afecta = (int) request()->query('afecta')) {
            $this->prepararNota($afecta);
        } else {
            $this->cambiarTipo();
            $this->agregarItem();
        }
    }

    private function empresasListas()
    {
        return $this->accesibles()->orderBy('razon_social')->get()->filter->listaParaEmitir()->values();
    }

    private function empresa(): ?Empresa
    {
        return $this->empresaId ? $this->accesibles()->find($this->empresaId) : null;
    }

    private function prepararNota(int $id): void
    {
        $empresa = $this->empresa();
        $af = $empresa ? Comprobante::where('empresa_id', $empresa->id)->find($id) : null;

        if ($af && ! $this->puede('anular', $empresa)) {
            $this->aviso = 'Tu usuario no puede emitir notas de crédito. Pídeselo al administrador de la empresa.';
            $this->cambiarTipo();
            $this->agregarItem();

            return;
        }

        if (! $af || ! $af->esValido() || ! in_array($af->tipo_doc, ['01', '03'], true)) {
            $this->aviso = 'Ese comprobante no admite nota de crédito (debe estar aceptado por SUNAT).';
            $this->cambiarTipo();
            $this->agregarItem();

            return;
        }

        $this->tipo_doc = '07';
        $this->afectado_id = $af->id;
        $this->moneda = $af->moneda;
        $this->cliente = ['tipo_doc' => $af->cli_tipo_doc, 'num_doc' => $af->cli_num_doc, 'nombre' => $af->cli_nombre,
            'direccion' => (string) $af->cli_direccion, 'email' => (string) $af->cli_email, 'telefono' => (string) $af->cli_telefono];
        $this->items = $af->items->map(fn ($i) => [
            'codigo' => (string) $i->codigo, 'descripcion' => $i->descripcion, 'unidad' => $i->unidad,
            'cantidad' => (string) (float) $i->cantidad, 'precio_unitario' => (string) (float) $i->precio_unitario, 'afectacion' => $i->afectacion,
        ])->all();
        $this->elegirSerie();
    }

    public function updatedEmpresaId(): void
    {
        $this->afectado_id = null;
        $this->cambiarTipo();

        // Las líneas aún vacías toman el régimen de IGV de la nueva empresa.
        foreach ($this->items as $i => $item) {
            if (blank($item['descripcion'] ?? null) && blank($item['precio_unitario'] ?? null)) {
                $this->items[$i]['afectacion'] = $this->empresa()?->afectacion_defecto ?: '10';
            }
        }
    }

    public function updatedTipoDoc(): void
    {
        $this->cambiarTipo();
    }

    private function cambiarTipo(): void
    {
        if ($this->tipo_doc === '07' && ! $this->afectado_id) {
            $this->tipo_doc = '03';
            $this->aviso = 'Para emitir una nota de crédito, ábrela desde el comprobante en Ventas.';
        }
        if ($this->tipo_doc === '01') {
            $this->cliente['tipo_doc'] = '6';
        } elseif ($this->tipo_doc === '03' && $this->cliente['tipo_doc'] === '6') {
            $this->cliente['tipo_doc'] = '1';
        }
        if ($this->tipo_doc !== '01') {
            $this->forma_pago = 'contado';
        }
        $this->elegirSerie();
    }

    private function elegirSerie(): void
    {
        $series = $this->seriesDisponibles();
        $this->serie = in_array($this->serie, $series, true) ? $this->serie : ($series[0] ?? '');
    }

    /** @return list<string> */
    private function seriesDisponibles(): array
    {
        $empresa = $this->empresa();

        if (! $empresa) {
            return [];
        }

        $q = $empresa->series()->where('ambiente', $empresa->ambiente())->where('activa', true)->where('tipo_doc', $this->tipo_doc);

        if ($this->tipo_doc === '07' && $this->afectado_id) {
            $letra = Comprobante::find($this->afectado_id)?->serie[0] ?? 'F';
            $q->where('serie', 'like', $letra.'%');
        }

        return $q->orderBy('serie')->pluck('serie')->all();
    }

    public function agregarItem(): void
    {
        if (count($this->items) < EmisionService::MAX_ITEMS) {
            $this->items[] = ['codigo' => '', 'descripcion' => '', 'unidad' => 'NIU', 'cantidad' => '1', 'precio_unitario' => '',
                'afectacion' => $this->empresa()?->afectacion_defecto ?: '10'];
        }
    }

    public function quitarItem(int $i): void
    {
        unset($this->items[$i]);
        $this->items = array_values($this->items);
    }

    /** Texto con que el producto aparece en la lista: con código delante si lo tiene. */
    public static function etiquetaProducto(Producto $p): string
    {
        return filled($p->codigo) ? $p->codigo.' · '.$p->descripcion : $p->descripcion;
    }

    /** Al elegir un producto del catálogo en la descripción, completa el resto de la línea. */
    public function updatedItems($valor, $clave): void
    {
        if (! preg_match('/^(\d+)\.descripcion$/', (string) $clave, $m) || ! isset($this->items[(int) $m[1]])) {
            return;
        }

        $texto = trim((string) $valor);
        $empresa = $this->empresa();

        if ($texto === '' || ! $empresa) {
            return;
        }

        $i = (int) $m[1];
        $catalogo = $this->productosActivos($empresa);
        $producto = $catalogo
            ->first(fn (Producto $p) => self::etiquetaProducto($p) === $texto || mb_strtolower($p->descripcion) === mb_strtolower($texto));

        if (! $producto) {
            // Se cambió la descripción de un producto elegido: su código ya no corresponde.
            $codigo = $this->items[$i]['codigo'] ?? '';
            if (filled($codigo) && $catalogo->contains('codigo', $codigo)) {
                $this->items[$i]['codigo'] = '';
            }

            return;
        }

        $this->items[$i]['codigo'] = (string) $producto->codigo;
        $this->items[$i]['descripcion'] = $producto->descripcion;
        $this->items[$i]['unidad'] = $producto->unidad;
        $this->items[$i]['afectacion'] = $producto->afectacion;

        if ($producto->moneda === $this->moneda) {
            $this->items[$i]['precio_unitario'] = (string) round($producto->precio, 4);
        } else {
            $this->aviso = 'El precio de '.$producto->descripcion.' está en '.($producto->moneda === 'USD' ? 'dólares' : 'soles').'; escríbelo en la moneda del comprobante.';
        }
    }

    private function productosActivos(?Empresa $empresa)
    {
        return $empresa
            ? $empresa->productos()->where('activo', true)->orderBy('descripcion')->limit(Productos::MAX)
                ->get(['id', 'codigo', 'descripcion', 'unidad', 'moneda', 'precio', 'afectacion'])
            : collect();
    }

    public function agregarCuota(): void
    {
        $this->cuotas[] = ['monto' => '', 'fecha_pago' => now()->addDays(30 * (count($this->cuotas) + 1))->format('Y-m-d')];
    }

    public function quitarCuota(int $i): void
    {
        unset($this->cuotas[$i]);
        $this->cuotas = array_values($this->cuotas);
    }

    public function updatedFormaPago(): void
    {
        if ($this->forma_pago === 'credito' && $this->cuotas === []) {
            $this->agregarCuota();
        }
    }

    public function buscarCliente(ConsultaDocumento $consulta): void
    {
        $this->resetErrorBag('cliente.num_doc');
        $num = preg_replace('/\D/', '', $this->cliente['num_doc']) ?? '';
        $empresa = $this->empresa();

        // 1) Clientes ya usados por la empresa: sin costo.
        if ($empresa && ($local = Cliente::where('empresa_id', $empresa->id)->where('num_doc', $num)->first())) {
            $this->cliente = ['tipo_doc' => $local->tipo_doc, 'num_doc' => $local->num_doc, 'nombre' => $local->nombre,
                'direccion' => (string) $local->direccion, 'email' => (string) $local->email, 'telefono' => (string) $local->telefono];

            return;
        }

        $r = $consulta->consultar($this->cuenta(), $num);

        if (! $r['ok']) {
            $this->addError('cliente.num_doc', $r['mensaje']);

            return;
        }

        $this->cliente['tipo_doc'] = strlen($num) === 11 ? '6' : '1';
        $this->cliente['num_doc'] = $num;
        $this->cliente['nombre'] = (string) $r['nombre'];
        $this->cliente['direccion'] = (string) ($r['datos']['direccion'] ?? $this->cliente['direccion']);
    }

    public function emitir(EmisionService $emision)
    {
        $this->resetValidation();
        $empresa = $this->empresa();

        if (! $empresa) {
            $this->addError('empresa', 'Elige una empresa lista para emitir.');

            return null;
        }

        $cliente = $this->cliente;
        if ($cliente['tipo_doc'] === '0') {
            $cliente['num_doc'] = '00000000';
            $cliente['nombre'] = filled($cliente['nombre']) ? $cliente['nombre'] : 'CLIENTES VARIOS';
        }

        try {
            $c = $emision->emitir($empresa, auth()->user(), [
                'tipo_doc' => $this->tipo_doc,
                'serie' => $this->serie,
                'moneda' => $this->moneda,
                'forma_pago' => $this->forma_pago,
                'fecha_vencimiento' => $this->forma_pago === 'credito' ? ($this->cuotas ? max(array_column($this->cuotas, 'fecha_pago')) : null) : null,
                'observacion' => $this->observacion ?: null,
                'cliente' => array_map(fn ($v) => is_string($v) ? trim($v) : $v, $cliente),
                'items' => $this->items,
                'cuotas' => $this->cuotas,
                'afectado_id' => $this->afectado_id,
                'motivo_codigo' => $this->tipo_doc === '07' ? $this->motivo_codigo : null,
                'motivo_descripcion' => $this->motivo_descripcion ?: null,
            ]);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return null;
        }

        session()->flash('ok', $c->tipoNombre().' '.$c->numeroCompleto().' registrada; se está enviando a SUNAT.');

        return $this->redirectRoute('app.ventas', ['empresa' => $empresa->id]);
    }

    public function render(CupoService $cupos)
    {
        $cuenta = $this->cuenta();
        $user = auth()->user();
        $afectado = $this->afectado_id ? Comprobante::find($this->afectado_id) : null;
        $tasa = $afectado?->tasaIgv() ?? $this->empresa()?->tasaIgv() ?? CalculoVenta::TASA_GENERAL;
        $lineas = array_map(fn ($i) => [
            'cantidad' => is_numeric($i['cantidad'] ?? null) ? $i['cantidad'] : 0,
            'precio_unitario' => is_numeric($i['precio_unitario'] ?? null) ? $i['precio_unitario'] : 0,
            'afectacion' => $i['afectacion'] ?? '10',
        ], $this->items);

        return view('livewire.ventas.emitir', [
            'empresas' => $this->empresasListas(),
            'empresa' => $this->empresa(),
            'series' => $this->seriesDisponibles(),
            'totales' => CalculoVenta::totales($lineas, $tasa),
            'tasa' => $tasa,
            'afectado' => $afectado,
            'disponibles' => $cupos->disponible($cuenta, 'comprobantes'),
            'puedeEmitir' => $user->limitadoPorEmpresa() || in_array($user->rolEnCuenta(), Empresa::PERMISOS['emitir'], true),
            'verEmpresas' => $user->idsConPermiso('ver_config') !== [],
            'hayEmpresas' => $this->accesibles()->exists(),
            'productos' => $this->productosActivos($this->empresa()),
            'whatsappAuto' => ($e = $this->empresa()) && $e->whatsapp_enabled && $e->whatsappVinculado() && $cuenta->permiteWhatsapp(),
        ]);
    }
}
