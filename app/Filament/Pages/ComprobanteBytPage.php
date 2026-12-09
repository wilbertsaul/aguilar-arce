<?php

namespace App\Filament\Pages;

use App\Models\Empresa;
use App\Services\Facturacion\ComprobanteByt;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Artisan;
use UnitEnum;

/** Empresa emisora y activación del comprobante de BYT SOLUTION por el cobro de planes. */
class ComprobanteBytPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected string $view = 'filament.pages.comprobante-byt';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Facturación';

    protected static ?string $navigationLabel = 'Comprobante de BYT';

    protected static ?string $title = 'Comprobante de BYT SOLUTION por el cobro de planes';

    protected static ?string $slug = 'comprobante-byt';

    protected static ?int $navigationSort = 4;

    public ?array $data = [];

    public function mount(ComprobanteByt $byt): void
    {
        $this->form->fill([
            'empresa_id' => $byt->empresa()?->id,
            'activo' => $byt->activo(),
        ]);
    }

    public function form(Schema $form): Schema
    {
        return $form
            ->schema([
                Section::make('Configuración')
                    ->description('BYT SOLUTION factura con este mismo sistema. Se configura una sola vez: 1) registra una cuenta para BYT en /registro; 2) en Cuentas, ábrela y usa «Es la cuenta de BYT SOLUTION» (queda sin plan ni límites); 3) configura su empresa en la aplicación (certificado, SOL, series); 4) elígela aquí y activa.')
                    ->schema([
                        Select::make('empresa_id')->label('Empresa emisora')
                            ->options(fn () => Empresa::whereHas('cuenta', fn ($q) => $q->where('interna', true))->with('cuenta:id,nombre')->orderBy('razon_social')->get()
                                ->mapWithKeys(fn (Empresa $e) => [$e->id => "{$e->razon_social} · {$e->ruc} · {$e->ambiente()} · cuenta {$e->cuenta?->nombre}"]))
                            ->searchable()
                            ->placeholder('Sin elegir'),
                        Toggle::make('activo')->label('Emitir automáticamente el comprobante de cada pago confirmado')
                            ->helperText('Se emite factura si el cliente dio RUC y boleta si dio DNI, y se le envía por correo. Si falla, el plan se activa igual y el comprobante queda con error para reintentar.'),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(ComprobanteByt $byt): void
    {
        $data = $this->form->getState();

        try {
            $byt->configurar($data['empresa_id'] ? (int) $data['empresa_id'] : null, (bool) $data['activo']);
            Notification::make()->success()->title('Configuración guardada')->send();
        } catch (\RuntimeException $e) {
            Notification::make()->danger()->title('No se pudo activar')->body($e->getMessage())->send();
            $this->data['activo'] = false;
        }
    }

    /** Emite todos los pendientes, también los pagos anteriores a la activación. */
    public function emitirPendientes(ComprobanteByt $byt): void
    {
        if (! $byt->activo()) {
            Notification::make()->danger()->title('Activa primero la función')->send();

            return;
        }

        Artisan::call('byt:comprobantes', ['--todos' => true]);
        Notification::make()->success()->title('Listo')->body(trim(Artisan::output()))->send();
    }

    public function getEstado(): array
    {
        $byt = app(ComprobanteByt::class);
        $empresa = $byt->empresa();

        return [
            'activo' => $byt->activo(),
            'motivo' => $byt->motivoNoLista($empresa),
            'empresa' => $empresa,
            'desde' => $byt->desde(),
            'pendientes' => (clone $byt->pendientes())->where('comprobante_estado', 'pendiente')->count(),
            'errores' => (clone $byt->pendientes())->where('comprobante_estado', 'error')->count(),
        ];
    }
}
