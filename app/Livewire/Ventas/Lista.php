<?php

namespace App\Livewire\Ventas;

use App\Jobs\EnviarComprobante;
use App\Livewire\Empresas\Concerns\ResuelveCuenta;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\SunatOperacion;
use App\Services\Facturacion\AnulacionService;
use App\Services\Facturacion\EnvioCorreo;
use App\Services\WhatsApp\EnvioWhatsApp;
use App\Services\WhatsApp\WahaClient;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

/** Comprobantes emitidos por las empresas de la cuenta. */
class Lista extends Component
{
    use ResuelveCuenta;
    use WithPagination;

    #[Url]
    public ?int $empresa = null;

    #[Url]
    public string $tipo = '';

    #[Url]
    public string $estado = '';

    #[Url]
    public string $buscar = '';

    public ?string $mensaje = null;

    public function mount(Cuenta $cuenta): void
    {
        abort_unless($cuenta->id === $this->cuenta()->id, 403);
    }

    public function updating($campo): void
    {
        if (in_array($campo, ['empresa', 'tipo', 'estado', 'buscar'], true)) {
            $this->resetPage();
        }
    }

    private function consulta()
    {
        $ids = $this->accesibles()->withTrashed()->pluck('id');

        return Comprobante::query()
            ->whereIn('empresa_id', $ids)
            ->when($this->empresa && $ids->contains($this->empresa), fn ($q) => $q->where('empresa_id', $this->empresa))
            ->when(array_key_exists($this->tipo, Comprobante::TIPOS), fn ($q) => $q->where('tipo_doc', $this->tipo))
            ->when(array_key_exists($this->estado, Comprobante::ESTADOS), fn ($q) => $q->where('estado', $this->estado))
            ->when(trim($this->buscar) !== '', function ($q) {
                $b = trim($this->buscar);
                $q->where(function ($q) use ($b) {
                    if (preg_match('/^([A-Z0-9]{4})-?(\d+)$/i', $b, $m)) {
                        $q->orWhere(fn ($q) => $q->where('serie', strtoupper($m[1]))->where('numero', (int) $m[2]));
                    }
                    $q->orWhere('cli_num_doc', 'like', $b.'%')->orWhere('cli_nombre', 'like', '%'.$b.'%');
                });
            });
    }

    /** El permiso se revisa en la empresa de ese comprobante: el rol puede variar entre empresas. */
    private function exigirEn(string $permiso, Comprobante $c): void
    {
        abort_unless(in_array($c->empresa_id, auth()->user()->idsConPermiso($permiso), true), 403);
    }

    /** Reintento manual de un comprobante con error de envío. */
    public function reenviar(int $id): void
    {
        $c = $this->consulta()->whereKey($id)->first();

        if (! $c || ! in_array($c->estado, ['error', 'pendiente'], true)) {
            $this->mensaje = 'Ese comprobante no se puede reenviar.';

            return;
        }
        $this->exigirEn('emitir', $c);

        EnviarComprobante::dispatch($c->id);
        $this->mensaje = $c->numeroCompleto().' se volvió a poner en cola de envío.';
    }

    /** Comprobante con el formulario de WhatsApp abierto. */
    public ?int $whatsappId = null;

    public string $whatsappTelefono = '';

    public ?string $whatsappError = null;

    public function abrirWhatsapp(int $id): void
    {
        $this->cerrarAnular();
        $this->cerrarCorreo();
        $c = $this->consulta()->whereKey($id)->first();

        if (! $c) {
            return;
        }

        $this->whatsappId = $c->id;
        $this->whatsappTelefono = (string) ($c->whatsapp_numero ?: $c->cli_telefono ?: $c->cliente?->telefono);
        $this->whatsappError = null;
    }

    public function cerrarWhatsapp(): void
    {
        $this->reset(['whatsappId', 'whatsappTelefono', 'whatsappError']);
    }

    public function enviarWhatsapp(EnvioWhatsApp $envio): void
    {
        // Siempre dentro de las empresas de la cuenta: el id del navegador no basta.
        $c = $this->whatsappId ? $this->consulta()->whereKey($this->whatsappId)->first() : null;

        if (! $c) {
            $this->cerrarWhatsapp();

            return;
        }

        $this->exigirEn('emitir', $c);
        $r = $envio->enviar($c, $this->whatsappTelefono);

        if (! $r['ok']) {
            $this->whatsappError = $r['mensaje'];

            return;
        }

        $this->cerrarWhatsapp();
        $this->mensaje = $r['mensaje'];
    }

    /** Comprobante con el formulario de correo abierto. */
    public ?int $correoId = null;

    public string $correoEmail = '';

    public ?string $correoError = null;

    public function abrirCorreo(int $id): void
    {
        $c = $this->consulta()->whereKey($id)->first();

        if (! $c) {
            return;
        }

        $this->cerrarWhatsapp();
        $this->cerrarAnular();
        $this->correoId = $c->id;
        $this->correoEmail = (string) ($c->correo_email ?: $c->cli_email ?: $c->cliente?->email);
        $this->correoError = null;
    }

    public function cerrarCorreo(): void
    {
        $this->reset(['correoId', 'correoEmail', 'correoError']);
    }

    public function enviarCorreo(EnvioCorreo $envio): void
    {
        $c = $this->correoId ? $this->consulta()->whereKey($this->correoId)->first() : null;

        if (! $c) {
            $this->cerrarCorreo();

            return;
        }

        $this->exigirEn('emitir', $c);
        $r = $envio->enviar($c, $this->correoEmail);

        if (! $r['ok']) {
            $this->correoError = $r['mensaje'];

            return;
        }

        $this->cerrarCorreo();
        $this->mensaje = $r['mensaje'];
    }

    /** Comprobante con el formulario de anulación abierto. */
    public ?int $anularId = null;

    public string $anularMotivo = '';

    public ?string $anularError = null;

    public function abrirAnular(int $id): void
    {
        $this->cerrarWhatsapp();
        $this->cerrarCorreo();
        $this->anularId = $this->consulta()->whereKey($id)->value('id');
        $this->reset(['anularMotivo', 'anularError']);
    }

    public function cerrarAnular(): void
    {
        $this->reset(['anularId', 'anularMotivo', 'anularError']);
    }

    public function anular(AnulacionService $anulaciones): void
    {
        $c = $this->anularId ? $this->consulta()->whereKey($this->anularId)->first() : null;

        if (! $c) {
            $this->cerrarAnular();

            return;
        }

        $this->exigirEn('anular', $c);

        try {
            $op = $anulaciones->anular($c, $this->anularMotivo, auth()->user());
        } catch (RuntimeException $e) {
            $this->anularError = $e->getMessage();

            return;
        }

        $this->cerrarAnular();
        $this->mensaje = match ($op->estado) {
            'aceptado', 'observado' => $c->numeroCompleto().' quedó anulado ante SUNAT.',
            'enviado' => 'Anulación de '.$c->numeroCompleto().' enviada. SUNAT la está procesando; el estado se actualiza solo.',
            default => 'SUNAT no aceptó la anulación de '.$c->numeroCompleto().': '.$op->sunat_descripcion,
        };
    }

    public function consultarAnulacion(int $id, AnulacionService $anulaciones): void
    {
        $op = SunatOperacion::query()->whereKey($id)
            ->whereIn('empresa_id', $this->accesibles()->withTrashed()->pluck('id'))->first();

        if (! $op) {
            return;
        }

        $op = $anulaciones->consultar($op);
        $this->mensaje = $op->estado === 'enviado'
            ? 'SUNAT aún está procesando la anulación. Vuelve a consultar en unos minutos.'
            : 'Anulación '.$op->referencia.': '.(Comprobante::ESTADOS[$op->estado] ?? $op->estado).'.';
    }

    public function render()
    {
        $comprobantes = $this->consulta()
            ->with(['empresa:id,cuenta_id,ruc,razon_social,produccion,whatsapp_session,whatsapp_vinculado_at', 'ultimaAnulacion'])
            ->latest('id')->paginate(25);
        $cuenta = $this->cuenta();

        return view('livewire.ventas.lista', [
            'comprobantes' => $comprobantes,
            'empresas' => $this->accesibles()->orderBy('razon_social')->get(['id', 'razon_social']),
            'enCurso' => $comprobantes->contains(fn ($c) => in_array($c->estado, ['pendiente', 'enviado'], true)
                || $c->ultimaAnulacion?->enCurso()),
            'idsEmitir' => $emitir = auth()->user()->idsConPermiso('emitir'),
            'idsAnular' => auth()->user()->idsConPermiso('anular'),
            'puedeEmitir' => $emitir !== [],
            'plazoAnulacion' => today()->subDays(AnulacionService::PLAZO_DIAS),
            'whatsappPlan' => WahaClient::configurado() && $cuenta->permiteWhatsapp(),
        ]);
    }
}
