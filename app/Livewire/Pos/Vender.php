<?php

namespace App\Livewire\Pos;

use App\Livewire\Pos\Concerns\EligeEmpresaPos;
use App\Models\CajaTurno;
use App\Models\Cliente;
use App\Models\Producto;
use App\Models\Venta;
use App\Services\Facturacion\ConsultaDocumento;
use App\Services\Pos\CajaService;
use App\Services\Pos\VentaService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Punto de venta (market): buscar o escanear, carrito, cliente y cobro.
 * El carrito solo guarda ids y cantidades; precios y totales salen de la base.
 */
class Vender extends Component
{
    use EligeEmpresaPos;

    #[Url]
    public ?int $empresa = null;

    public string $buscar = '';

    /** @var list<array{producto_id: int, cantidad: string, descuento: string}> */
    public array $carrito = [];

    public string $documento = '03';

    public array $cliente = ['tipo_doc' => '0', 'num_doc' => '', 'nombre' => '', 'direccion' => ''];

    public string $descuento = '';

    public bool $cobrando = false;

    /** Monto y número de operación por medio de pago. */
    public array $pagos = [];

    /** Clave del intento de cobro: la misma en un doble clic, nueva después de cada venta. */
    public string $clave = '';

    public ?int $ultimaVenta = null;

    public ?string $mensaje = null;

    public bool $error = false;

    public function mount(): void
    {
        $this->clave = (string) Str::uuid();
        $this->reiniciarPagos();
    }

    public function updatedEmpresa(): void
    {
        $this->limpiar();
        $this->mensaje = null;
    }

    private function reiniciarPagos(): void
    {
        $this->pagos = collect(array_keys(CajaTurno::MEDIOS))->mapWithKeys(fn ($m) => [$m => ['monto' => '', 'operacion' => '']])->all();
    }

    private function aviso(string $texto, bool $error = false): void
    {
        $this->mensaje = $texto;
        $this->error = $error;
    }

    /** Enter en el buscador: código de barras o código exacto suma uno; si hay un solo resultado, lo agrega. */
    public function escanear(?string $leido = null): void
    {
        // El lector teclea muy rápido: el código llega con el Enter, sin esperar a que se sincronice el buscador.
        $texto = trim($leido ?? $this->buscar);
        if ($texto === '') {
            return;
        }

        $empresa = $this->exigirEmpresa();
        $q = Producto::where('empresa_id', $empresa->id)->where('activo', true);
        $p = (clone $q)->where(fn ($w) => $w->where('codigo_barras', $texto)->orWhere('codigo', mb_strtoupper($texto)))->first();

        if (! $p) {
            $encontrados = $this->resultados($texto)->take(2);
            $p = $encontrados->count() === 1 ? $encontrados->first() : null;
        }

        if ($p) {
            $this->buscar = '';
            $this->agregar($p->id, false);
        } else {
            $this->aviso("No hay un producto con el código «{$texto}». Elige de la lista o búscalo por nombre.", true);
        }
    }

    /** $limpiar: vaciar el buscador del navegador (al elegir de la lista; al escanear ya lo vació el navegador). */
    public function agregar(int $productoId, bool $limpiar = true): void
    {
        $empresa = $this->exigirEmpresa();
        $p = Producto::where('empresa_id', $empresa->id)->where('activo', true)->findOrFail($productoId);

        foreach ($this->carrito as $i => $l) {
            if ((int) $l['producto_id'] === $p->id) {
                // Leer el mismo código suma cantidad (en productos por peso, se corrige a mano).
                $this->carrito[$i]['cantidad'] = (string) ((float) $l['cantidad'] + 1);
                $this->limpiarBuscador($limpiar);
                $this->mensaje = null;

                return;
            }
        }

        if (count($this->carrito) >= VentaService::MAX_ITEMS) {
            $this->aviso('Llegaste al máximo de líneas por venta.', true);

            return;
        }

        $this->carrito[] = ['producto_id' => $p->id, 'cantidad' => '1', 'descuento' => ''];
        $this->limpiarBuscador($limpiar);
        $this->mensaje = null;
    }

    private function limpiarBuscador(bool $navegador = true): void
    {
        $this->buscar = '';
        if ($navegador) {
            $this->dispatch('pos-limpiar-buscar');
        }
    }

    public function quitar(int $i): void
    {
        unset($this->carrito[$i]);
        $this->carrito = array_values($this->carrito);
    }

    public function limpiar(): void
    {
        $this->carrito = [];
        $this->descuento = '';
        $this->cliente = ['tipo_doc' => '0', 'num_doc' => '', 'nombre' => '', 'direccion' => ''];
        $this->documento = '03';
        $this->cobrando = false;
        $this->reiniciarPagos();
        $this->resetValidation();
    }

    /** Busca el cliente: primero en los clientes de la empresa, luego en RENIEC/SUNAT (usa consultas del plan). */
    public function buscarCliente(ConsultaDocumento $consulta): void
    {
        $empresa = $this->exigirEmpresa();
        $num = preg_replace('/\D/', '', (string) $this->cliente['num_doc']);
        $tipo = strlen($num) === 11 ? '6' : (strlen($num) === 8 ? '1' : null);

        if (! $tipo) {
            $this->addError('cliente', 'Escribe un DNI de 8 dígitos o un RUC de 11.');

            return;
        }

        $this->resetValidation('cliente');
        $guardado = Cliente::where('empresa_id', $empresa->id)->where('tipo_doc', $tipo)->where('num_doc', $num)->first();
        if ($guardado) {
            $this->cliente = ['tipo_doc' => $tipo, 'num_doc' => $num, 'nombre' => $guardado->nombre, 'direccion' => (string) $guardado->direccion];

            return;
        }

        $r = $consulta->consultar($this->cuenta(), $num);
        if (! $r['ok']) {
            $this->cliente['tipo_doc'] = $tipo;
            $this->addError('cliente', $r['mensaje'] ?? 'No se encontró. Escribe el nombre a mano.');

            return;
        }

        $this->cliente = ['tipo_doc' => $tipo, 'num_doc' => $num, 'nombre' => $r['nombre'],
            'direccion' => (string) ($r['datos']['direccion_completa'] ?? $r['datos']['direccion'] ?? '')];
    }

    public function clienteVarios(): void
    {
        $this->cliente = ['tipo_doc' => '0', 'num_doc' => '', 'nombre' => '', 'direccion' => ''];
        if ($this->documento === '01') {
            $this->documento = '03';
        }
    }

    /** Guarda el carrito para atender a otro cliente. Queda en la sesión de este usuario. */
    public function ponerEnEspera(): void
    {
        if ($this->carrito === []) {
            return;
        }
        $clave = $this->claveEspera();
        $espera = session($clave, []);
        if (count($espera) >= 10) {
            $this->aviso('Ya tienes 10 ventas en espera.', true);

            return;
        }
        $espera[] = ['carrito' => $this->carrito, 'cliente' => $this->cliente, 'documento' => $this->documento,
            'descuento' => $this->descuento, 'hora' => now()->format('H:i')];
        session([$clave => $espera]);
        $this->limpiar();
        $this->aviso('Venta en espera.');
    }

    public function retomar(int $i): void
    {
        $clave = $this->claveEspera();
        $espera = session($clave, []);
        if (! isset($espera[$i])) {
            return;
        }
        $e = $espera[$i];
        unset($espera[$i]);
        session([$clave => array_values($espera)]);

        // Lo que se estaba atendiendo pasa a espera.
        if ($this->carrito !== []) {
            $this->ponerEnEspera();
        }

        $this->carrito = $e['carrito'];
        $this->cliente = $e['cliente'];
        $this->documento = $e['documento'];
        $this->descuento = $e['descuento'];
        $this->mensaje = null;
    }

    private function claveEspera(): string
    {
        return 'pos.espera.'.$this->exigirEmpresa()->id;
    }

    public function abrirCobro(VentaService $ventas): void
    {
        $empresa = $this->exigirEmpresa();
        if ($this->carrito === []) {
            return;
        }
        if ($motivo = $ventas->motivoNoCobro($empresa, auth()->user(), $this->documento)) {
            $this->aviso($motivo, true);

            return;
        }
        $this->reiniciarPagos();
        $this->cobrando = true;
    }

    /** Pone el total en un medio de pago (botón "Exacto"). */
    public function exacto(string $medio): void
    {
        if (! array_key_exists($medio, CajaTurno::MEDIOS)) {
            return;
        }
        $this->reiniciarPagos();
        $this->pagos[$medio]['monto'] = number_format($this->resumen()['total'], 2, '.', '');
    }

    public function cobrar(VentaService $ventas): void
    {
        $empresa = $this->exigirEmpresa();

        try {
            $venta = $ventas->cobrar($empresa, auth()->user(), [
                'clave' => $this->clave,
                'documento' => $this->documento,
                'cliente' => $this->cliente,
                'descuento' => $this->descuento,
                'items' => $this->carrito,
                'pagos' => collect($this->pagos)->map(fn ($p, $medio) => ['medio' => $medio] + $p)->values()->all(),
            ]);
        } catch (ValidationException $e) {
            $this->aviso(collect($e->errors())->flatten()->first() ?? 'No se pudo cobrar.', true);

            return;
        }

        $this->ultimaVenta = $venta->id;
        $this->clave = (string) Str::uuid();
        $this->limpiar();
        $this->aviso('Venta '.$venta->numeroInterno().' cobrada.'.($venta->vuelto > 0 ? ' Vuelto: S/ '.number_format($venta->vuelto, 2).'.' : ''));
        $this->dispatch('venta-cobrada', url: route('app.pos.ticket', $venta));
    }

    private function resultados(string $texto)
    {
        $empresa = $this->empresaElegida();

        return Producto::where('empresa_id', $empresa?->id ?? 0)->where('activo', true)
            ->where(fn ($w) => $w->where('descripcion', 'like', '%'.$texto.'%')->orWhere('codigo', 'like', $texto.'%')->orWhere('codigo_barras', $texto))
            ->orderBy('descripcion')->limit(12)->get();
    }

    /** Líneas con los datos de la base y montos estimados (el cobro los vuelve a calcular). */
    private function resumen(): array
    {
        $empresa = $this->empresaElegida();
        $productos = Producto::where('empresa_id', $empresa?->id ?? 0)->whereIn('id', array_column($this->carrito, 'producto_id'))->get()->keyBy('id');
        $lineas = [];
        $subtotal = 0.0;
        $descuentos = 0.0;

        foreach ($this->carrito as $i => $l) {
            $p = $productos[(int) $l['producto_id']] ?? null;
            if (! $p) {
                continue;
            }
            $importe = round(max(0, (float) $l['cantidad']) * $p->precio, 2);
            $desc = round(max(0, (float) $l['descuento']), 2);
            $subtotal += $importe;
            $descuentos += $desc;
            $lineas[$i] = ['producto' => $p, 'importe' => $importe, 'descuento' => $desc];
        }

        $descuentos += round(max(0, (float) $this->descuento), 2);
        $total = max(0, round($subtotal - $descuentos, 2));
        $pagado = round(collect($this->pagos)->sum(fn ($p) => (float) ($p['monto'] ?: 0)), 2);

        return ['lineas' => $lineas, 'subtotal' => round($subtotal, 2), 'descuentos' => round($descuentos, 2), 'total' => $total,
            'pagado' => $pagado, 'vuelto' => max(0, round($pagado - $total, 2)), 'falta' => max(0, round($total - $pagado, 2))];
    }

    public function render(CajaService $cajas)
    {
        $empresa = $this->empresaElegida();
        $user = auth()->user();
        $texto = trim($this->buscar);

        return view('livewire.pos.vender', [
            'empresas' => $this->empresas(),
            'empresaActual' => $empresa,
            'turno' => $empresa ? $cajas->turnoDe($empresa, $user) : null,
            'resultados' => $empresa && mb_strlen($texto) >= 2 ? $this->resultados($texto) : collect(),
            'rapidos' => $empresa ? Producto::where('empresa_id', $empresa->id)->where('activo', true)->where('boton_rapido', true)->orderBy('descripcion')->limit(16)->get() : collect(),
            'resumen' => $this->resumen(),
            'espera' => $empresa ? session('pos.espera.'.$empresa->id, []) : [],
            'medios' => CajaTurno::MEDIOS,
            'documentos' => collect(Venta::DOCUMENTOS)->filter(fn ($n, $k) => $k !== 'NV' || $empresa?->nota_interna)->all(),
            'ultima' => $this->ultimaVenta && $empresa ? $empresa->ventas()->find($this->ultimaVenta) : null,
            'descuentoMax' => $empresa && ! $user->puede('administrar_pos', $empresa) ? $empresa->descuento_max : null,
        ]);
    }
}
