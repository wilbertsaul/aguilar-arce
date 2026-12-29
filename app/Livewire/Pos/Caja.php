<?php

namespace App\Livewire\Pos;

use App\Livewire\Pos\Concerns\EligeEmpresaPos;
use App\Models\CajaTurno;
use App\Services\Pos\CajaService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Apertura, ingresos y egresos, y cierre con conteo del turno de caja del usuario. */
class Caja extends Component
{
    use EligeEmpresaPos;

    #[Url]
    public ?int $empresa = null;

    public ?int $caja = null;

    public string $montoInicial = '';

    public string $movTipo = 'egreso';

    public string $movMonto = '';

    public string $movMotivo = '';

    public array $contado = [];

    public string $observacion = '';

    public ?string $mensaje = null;

    public ?int $cerrado = null;

    public function abrir(CajaService $cajas): void
    {
        $empresa = $this->exigirEmpresa();
        $this->resetValidation();

        try {
            $cajas->abrir($empresa, auth()->user(), (int) $this->caja, (float) str_replace(',', '.', $this->montoInicial ?: '0'));
            $this->mensaje = 'Caja abierta. Ya puedes vender.';
            $this->montoInicial = '';
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
        }
    }

    public function registrarMovimiento(CajaService $cajas): void
    {
        $empresa = $this->exigirEmpresa();
        $turno = $cajas->turnoDe($empresa, auth()->user()) ?? abort(404);
        $this->resetValidation();

        try {
            $cajas->movimiento($turno, auth()->user(), $this->movTipo, (float) $this->movMonto, $this->movMotivo);
            $this->mensaje = ($this->movTipo === 'ingreso' ? 'Ingreso' : 'Egreso').' registrado.';
            $this->reset(['movMonto', 'movMotivo']);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
        }
    }

    public function cerrar(CajaService $cajas): void
    {
        $empresa = $this->exigirEmpresa();
        $turno = $cajas->turnoDe($empresa, auth()->user()) ?? abort(404);
        $this->resetValidation();

        try {
            $t = $cajas->cerrar($turno, auth()->user(), collect($this->contado)->map(fn ($v) => $v === null ? null : str_replace(',', '.', (string) $v))->all(), $this->observacion);
            $this->cerrado = $t->id;
            $this->reset(['contado', 'observacion']);
            $this->mensaje = 'Caja cerrada.';
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
        }
    }

    public function render(CajaService $cajas)
    {
        $empresa = $this->empresaElegida();
        $turno = $empresa ? $cajas->turnoDe($empresa, auth()->user()) : null;
        $lista = $empresa && ! $turno ? $cajas->cajas($empresa)->load('turnoAbierto.user') : collect();
        $this->caja ??= $lista->first(fn ($c) => ! $c->turnoAbierto)?->id;

        return view('livewire.pos.caja', [
            'empresas' => $this->empresas(),
            'empresaActual' => $empresa,
            'turno' => $turno,
            'cajas' => $lista,
            'esperado' => $turno ? $cajas->esperado($turno) : [],
            'movimientos' => $turno ? $turno->movimientos()->latest('id')->get() : collect(),
            'ventas' => $turno ? $turno->ventas()->where('estado', '!=', 'anulada')->selectRaw('count(*) as n, coalesce(sum(total),0) as total')->first() : null,
            'reembolsos' => $turno ? (float) \App\Models\Devolucion::where('turno_id', $turno->id)->sum('reembolso') : 0.0,
            'medios' => CajaTurno::MEDIOS,
            'resumenCierre' => $this->cerrado && $empresa ? CajaTurno::where('empresa_id', $empresa->id)->where('user_id', auth()->id())->find($this->cerrado) : null,
        ]);
    }
}
