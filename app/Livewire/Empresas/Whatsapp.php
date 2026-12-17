<?php

namespace App\Livewire\Empresas;

use App\Livewire\Empresas\Concerns\ResuelveCuenta;
use App\Models\Empresa;
use App\Services\WhatsApp\Telefono;
use App\Services\WhatsApp\WahaClient;
use App\Services\WhatsApp\WhatsAppEmpresa;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Sección WhatsApp de la empresa: vincular su número por QR, activar el envío
 * automático, mandar un mensaje de prueba y desvincular.
 */
class Whatsapp extends Component
{
    use ResuelveCuenta;

    #[Locked]
    public int $empresaId;

    /** @var array{estado: string, numero: ?string, qr: ?string, mensaje: ?string} */
    public array $estado = ['estado' => 'sin_vincular', 'numero' => null, 'qr' => null, 'mensaje' => null];

    public string $telefonoPrueba = '';

    public ?string $ok = null;

    public ?string $error = null;

    public function mount(int $empresaId): void
    {
        $empresa = $this->empresaDeLaCuenta($empresaId);
        $this->exigir('ver_config', $empresa);
        $this->empresaId = $empresa->id;
        $this->refrescar(app(WhatsAppEmpresa::class));
    }

    private function empresa(): Empresa
    {
        return $this->empresaDeLaCuenta($this->empresaId);
    }

    /** Se llama también por sondeo mientras se espera el escaneo del QR. */
    public function refrescar(WhatsAppEmpresa $whatsapp): void
    {
        $empresa = $this->empresa();

        if ($whatsapp->motivoNoDisponible($empresa) !== null && ! $empresa->whatsappVinculado()) {
            return;
        }

        $anterior = $this->estado['estado'];
        $this->estado = $whatsapp->estado($empresa);

        if ($anterior === 'qr' && $this->estado['estado'] === 'vinculado') {
            $this->ok = 'WhatsApp vinculado al '.Telefono::mostrar($this->estado['numero']).'.';
        }
    }

    public function vincular(WhatsAppEmpresa $whatsapp): void
    {
        $this->exigir('configurar', $this->empresa());
        $this->reset(['ok', 'error']);
        $empresa = $this->empresa();

        if ($motivo = $whatsapp->motivoNoDisponible($empresa)) {
            $this->error = $motivo;

            return;
        }

        $this->estado = $whatsapp->vincular($empresa);

        if ($this->estado['estado'] === 'error') {
            $this->error = $this->estado['mensaje'] ?: 'No se pudo iniciar la vinculación.';
        }
    }

    public function desvincular(WhatsAppEmpresa $whatsapp): void
    {
        $this->exigir('configurar', $this->empresa());
        $whatsapp->desvincular($this->empresa());
        $this->estado = ['estado' => 'sin_vincular', 'numero' => null, 'qr' => null, 'mensaje' => null];
        $this->ok = 'Se desvinculó el WhatsApp de la empresa.';
        $this->error = null;
    }

    public function alternarAutomatico(): void
    {
        $this->exigir('configurar', $this->empresa());
        $empresa = $this->empresa();
        $empresa->forceFill(['whatsapp_enabled' => ! $empresa->whatsapp_enabled])->save();
        $this->ok = $empresa->whatsapp_enabled
            ? 'Envío automático activado: el PDF se manda al celular del cliente cuando SUNAT acepta el comprobante.'
            : 'Envío automático desactivado. Puedes enviar cada comprobante desde Ventas.';
        $this->error = null;
    }

    public function enviarPrueba(): void
    {
        $this->exigir('configurar', $this->empresa());
        $this->reset(['ok', 'error']);
        $empresa = $this->empresa();
        $numero = Telefono::normalizar($this->telefonoPrueba);

        if (! $empresa->whatsappVinculado() || ! ($cliente = WahaClient::desdeConfig())) {
            $this->error = 'Primero vincula el WhatsApp de la empresa.';

            return;
        }
        if ($numero === null) {
            $this->error = 'Indica un número de celular válido.';

            return;
        }
        if (RateLimiter::tooManyAttempts('whatsapp-prueba:'.$empresa->id, 5)) {
            $this->error = 'Enviaste varias pruebas seguidas. Espera un minuto.';

            return;
        }
        RateLimiter::hit('whatsapp-prueba:'.$empresa->id, 60);

        $r = $cliente->enviarTexto($empresa->whatsapp_session, Telefono::chatId($numero),
            'Mensaje de prueba de '.($empresa->nombre_comercial ?: $empresa->razon_social).': el envío de comprobantes por WhatsApp está listo.');

        $r['ok'] ? $this->ok = 'Mensaje de prueba enviado a '.Telefono::mostrar($numero).'.'
            : $this->error = 'No se pudo enviar: '.$r['error'];
    }

    public function render(WhatsAppEmpresa $whatsapp)
    {
        $empresa = $this->empresa();

        return view('livewire.empresas.whatsapp', [
            'empresa' => $empresa,
            'motivo' => $whatsapp->motivoNoDisponible($empresa),
            'puedeConfigurar' => $this->puede('configurar', $empresa),
            'verPlan' => ! auth()->user()->limitadoPorEmpresa(),
        ]);
    }
}
