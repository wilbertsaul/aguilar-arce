<?php

namespace App\Livewire\Empresas;

use App\Livewire\Empresas\Concerns\ResuelveCuenta;
use App\Models\ComprobanteItem;
use App\Models\Empresa;
use App\Models\Serie;
use App\Models\TasaIgv;
use App\Services\Facturacion\CertificadoService;
use App\Services\Facturacion\EmpresaService;
use App\Services\Facturacion\LogoService;
use App\Services\Facturacion\PruebaConexion;
use App\Services\Facturacion\SerieService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use RuntimeException;

/**
 * Asistente de configuración de una empresa. Las claves guardadas nunca se
 * envían al navegador: los campos de clave vienen vacíos y, si se dejan así,
 * se conserva la clave actual.
 */
class Configurar extends Component
{
    use ResuelveCuenta;
    use WithFileUploads;

    public const SECCIONES = [
        'datos' => 'Datos y domicilio',
        'certificado' => 'Certificado digital',
        'sol' => 'Clave SOL',
        'api' => 'API SUNAT',
        'series' => 'Series',
        'venta' => 'Punto de venta e IGV',
        'marca' => 'Logo y ticket',
        'whatsapp' => 'WhatsApp',
        'revision' => 'Revisión',
    ];

    #[Locked]
    public int $empresaId;

    public string $seccion = 'datos';

    public ?string $ok = null;

    public ?string $error = null;

    // Datos y domicilio
    public string $razon_social = '';

    public string $nombre_comercial = '';

    public string $direccion = '';

    public string $ubigeo = '';

    public string $departamento = '';

    public string $provincia = '';

    public string $distrito = '';

    public string $urbanizacion = '';

    public string $cod_establecimiento = '0000';

    public string $email = '';

    public string $telefono = '';

    // Certificado
    public $archivo = null;

    public string $certificado_clave = '';

    // SOL
    public string $sol_usuario = '';

    public string $sol_clave = '';

    public string $sol2_usuario = '';

    public string $sol2_clave = '';

    // API SUNAT
    public string $api_client_id = '';

    public string $api_client_secret = '';

    // Punto de venta e IGV
    public string $pos_tipo = 'ninguno';

    public string $afectacion_defecto = '10';

    public string $regimen_igv = 'general';

    public bool $vende_sin_stock = false;

    public bool $nota_interna = false;

    public string $descuento_max = '10';

    // Logo y ticket
    public $logo = null;

    public string $color = '';

    public int|string $ticket_ancho = 80;

    public string $ticket_pie = '';

    /** @var array<int, array{serie: string, siguiente: int|string, activa: bool}> */
    public array $series = [];

    public ?array $revision = null;

    public function mount(Empresa $empresa): void
    {
        $empresa = $this->empresaDeLaCuenta($empresa->id);
        $this->exigir('ver_config', $empresa);
        $this->empresaId = $empresa->id;
        $this->cargar($empresa);

        if (in_array(request()->query('seccion'), array_keys(self::SECCIONES), true)) {
            $this->seccion = request()->query('seccion');
        }
    }

    private function empresa(): Empresa
    {
        $empresa = $this->empresaDeLaCuenta($this->empresaId);
        $this->exigir('ver_config', $empresa);

        return $empresa;
    }

    private function cargar(Empresa $e): void
    {
        foreach (['razon_social', 'nombre_comercial', 'direccion', 'ubigeo', 'departamento', 'provincia', 'distrito',
            'urbanizacion', 'email', 'telefono', 'pos_tipo', 'afectacion_defecto', 'regimen_igv', 'color', 'ticket_ancho', 'ticket_pie', 'sol_usuario', 'sol2_usuario'] as $campo) {
            $this->{$campo} = (string) $e->{$campo};
        }
        $this->vende_sin_stock = (bool) $e->vende_sin_stock;
        $this->nota_interna = (bool) $e->nota_interna;
        $this->descuento_max = rtrim(rtrim(number_format((float) $e->descuento_max, 2, '.', ''), '0'), '.');
        $this->cod_establecimiento = $e->codigoEstablecimiento();
        $this->reset(['sol_clave', 'sol2_clave', 'api_client_id', 'api_client_secret', 'certificado_clave', 'archivo', 'logo']);

        $this->series = $e->series()->orderBy('ambiente')->orderBy('tipo_doc')->get()
            ->mapWithKeys(fn (Serie $s) => [$s->id => ['serie' => $s->serie, 'siguiente' => $s->siguiente, 'activa' => $s->activa]])
            ->all();
    }

    public function ir(string $seccion): void
    {
        if (array_key_exists($seccion, self::SECCIONES)) {
            $this->seccion = $seccion;
            $this->reset(['ok', 'error']);
            $this->resetValidation();
        }
    }

    private function listo(string $mensaje): void
    {
        $this->ok = $mensaje;
        $this->error = null;
        $this->cargar($this->empresa());
    }

    public function guardarDatos(): void
    {
        $this->exigir('configurar', $this->empresa());
        $this->resetValidation();
        $this->cod_establecimiento = str_pad(preg_replace('/\D/', '', $this->cod_establecimiento) ?: '0', 4, '0', STR_PAD_LEFT);

        $v = $this->validate([
            'razon_social' => ['required', 'string', 'max:200'],
            'nombre_comercial' => ['nullable', 'string', 'max:150'],
            'direccion' => ['required', 'string', 'max:250'],
            'ubigeo' => ['required', 'digits:6'],
            'departamento' => ['required', 'string', 'max:60'],
            'provincia' => ['required', 'string', 'max:60'],
            'distrito' => ['required', 'string', 'max:60'],
            'urbanizacion' => ['nullable', 'string', 'max:100'],
            'cod_establecimiento' => ['required', 'digits:4'],
            'email' => ['nullable', 'email', 'max:150'],
            'telefono' => ['nullable', 'string', 'max:30'],
        ], ['ubigeo.digits' => 'El ubigeo tiene 6 dígitos (figura en tu ficha RUC).']);

        $v['razon_social'] = mb_strtoupper(trim($v['razon_social']));
        foreach (['departamento', 'provincia', 'distrito', 'direccion', 'urbanizacion'] as $c) {
            $v[$c] = filled($v[$c] ?? null) ? mb_strtoupper(trim($v[$c])) : null;
        }

        $this->empresa()->update($v);
        $this->listo('Datos guardados.');
    }

    public function subirCertificado(CertificadoService $certificados): void
    {
        $this->exigir('configurar', $this->empresa());
        $this->resetValidation();
        $this->validate([
            'archivo' => ['required', 'file', 'max:200'],
            'certificado_clave' => ['nullable', 'string', 'max:200'],
        ], ['archivo.required' => 'Elige el archivo .pfx o .p12 de tu certificado.']);

        $ext = strtolower($this->archivo->getClientOriginalExtension());
        if (! in_array($ext, CertificadoService::EXTENSIONES, true)) {
            $this->addError('archivo', 'Sube un archivo .pfx, .p12 o .pem.');

            return;
        }

        $empresa = $this->empresa();

        try {
            $datos = $certificados->guardar($empresa, (string) $this->archivo->get(), $this->certificado_clave);
        } catch (RuntimeException $e) {
            $this->error = $e->getMessage();
            $this->ok = null;

            return;
        } finally {
            $this->archivo?->delete();
        }

        // La clave del .pfx no se guarda: el PEM normalizado ya no la necesita.
        $empresa->update($datos + ['certificado_clave' => null]);
        $this->listo('Certificado guardado: '.$datos['certificado_titular'].'.');
    }

    public function generarCertificadoPrueba(CertificadoService $certificados): void
    {
        $this->exigir('configurar', $this->empresa());
        $empresa = $this->empresa();

        try {
            $empresa->update($certificados->generarPrueba($empresa) + ['certificado_clave' => null]);
        } catch (RuntimeException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->listo('Se generó un certificado de prueba. Solo sirve para emitir en beta.');
    }

    public function usarSolDePrueba(): void
    {
        $this->exigir('configurar', $this->empresa());
        $empresa = $this->empresa();

        if ($empresa->produccion) {
            $this->error = 'El usuario de prueba solo funciona en beta.';

            return;
        }

        $empresa->usarSolDePrueba();
        $this->listo('Se configuró el usuario SOL de pruebas de SUNAT (MODDATOS). Solo sirve en beta.');
    }

    public function guardarSol(): void
    {
        $this->exigir('configurar', $this->empresa());
        $this->resetValidation();
        $empresa = $this->empresa();

        $this->sol_usuario = strtoupper(trim($this->sol_usuario));
        $this->sol2_usuario = strtoupper(trim($this->sol2_usuario));

        $this->validate([
            'sol_usuario' => ['required', 'alpha_num', 'max:30'],
            'sol_clave' => [Rule::requiredIf(! $empresa->tieneSol() || $this->sol_usuario !== $empresa->sol_usuario), 'nullable', 'string', 'max:100'],
            // Los comprobantes se envían solo con el secundario; sin él únicamente vale MODDATOS en beta.
            'sol2_usuario' => [Rule::requiredIf($this->sol_usuario !== 'MODDATOS'), 'nullable', 'alpha_num', 'max:30', 'different:sol_usuario', Rule::notIn(['MODDATOS'])],
            'sol2_clave' => [Rule::requiredIf(filled($this->sol2_usuario) && (! $empresa->tieneSolSecundario() || $this->sol2_usuario !== $empresa->sol2_usuario)), 'nullable', 'string', 'max:100'],
        ], [
            'sol_clave.required' => 'Ingresa la clave SOL.',
            'sol2_clave.required' => 'Ingresa la clave del usuario secundario.',
            'sol2_usuario.different' => 'El usuario secundario debe ser distinto del principal.',
            'sol2_usuario.required' => 'Ingresa el usuario secundario: es el que envía los comprobantes a SUNAT.',
            'sol2_usuario.not_in' => 'MODDATOS va en el usuario principal y solo sirve en beta.',
        ]);

        $cambios = ['sol_usuario' => $this->sol_usuario, 'sol2_usuario' => $this->sol2_usuario ?: null];
        if (filled($this->sol_clave)) {
            $cambios['sol_clave'] = $this->sol_clave;
        }
        if (blank($this->sol2_usuario)) {
            $cambios['sol2_clave'] = null;
        } elseif (filled($this->sol2_clave)) {
            $cambios['sol2_clave'] = $this->sol2_clave;
        }

        $empresa->update($cambios);
        $this->listo('Clave SOL guardada.');
    }

    public function guardarApi(): void
    {
        $this->exigir('configurar', $this->empresa());
        $this->resetValidation();
        $this->validate([
            'api_client_id' => ['required', 'string', 'max:100'],
            'api_client_secret' => ['required', 'string', 'max:200'],
        ]);

        $this->empresa()->update(['api_client_id' => trim($this->api_client_id), 'api_client_secret' => trim($this->api_client_secret)]);
        $this->listo('Credenciales de la API SUNAT guardadas.');
    }

    public function borrarApi(): void
    {
        $this->exigir('configurar', $this->empresa());
        $this->empresa()->update(['api_client_id' => null, 'api_client_secret' => null]);
        $this->listo('Credenciales de la API SUNAT eliminadas.');
    }

    public function guardarSeries(): void
    {
        $this->exigir('configurar', $this->empresa());
        $this->resetValidation();
        $empresa = $this->empresa();
        $filas = $empresa->series()->get()->keyBy('id');
        $errores = [];
        $usadas = [];

        foreach ($this->series as $id => $s) {
            $fila = $filas->get((int) $id);
            if (! $fila) {
                continue;
            }

            $codigo = strtoupper(trim((string) ($s['serie'] ?? '')));
            $siguiente = filter_var($s['siguiente'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99999999]]);

            if ($msg = SerieService::validar($fila->tipo_doc, $codigo)) {
                $errores["series.{$id}.serie"] = $msg;
            } elseif (isset($usadas[$codigo])) {
                $errores["series.{$id}.serie"] = "La serie {$codigo} está repetida.";
            }
            if ($siguiente === false) {
                $errores["series.{$id}.siguiente"] = 'El siguiente número debe ser 1 o mayor.';
            }
            $usadas[$codigo] = true;
        }

        if ($errores) {
            foreach ($errores as $k => $m) {
                $this->addError($k, $m);
            }

            return;
        }

        foreach ($this->series as $id => $s) {
            $filas->get((int) $id)?->update([
                'serie' => strtoupper(trim($s['serie'])),
                'siguiente' => (int) $s['siguiente'],
                'activa' => (bool) ($s['activa'] ?? false),
            ]);
        }

        $this->listo('Series guardadas.');
    }

    /** Solo el dueño: cambia lo que la empresa usa para vender, sin borrar lo registrado. */
    public function guardarPos(EmpresaService $servicio): void
    {
        $empresa = $this->empresa();
        $this->exigir('cambiar_pos', $empresa);
        $this->resetValidation();

        try {
            $servicio->cambiarPos($empresa, $this->pos_tipo);
        } catch (RuntimeException $e) {
            $this->addError('pos_tipo', $e->getMessage());

            return;
        }

        $this->listo('Punto de venta actualizado: '.$empresa->posNombre().'.');
    }

    /** Reglas de venta del punto de venta (dueño o administrador de la empresa). */
    public function guardarReglasPos(): void
    {
        $empresa = $this->empresa();
        $this->exigir('configurar', $empresa);
        $this->resetValidation();
        $v = $this->validate([
            'vende_sin_stock' => ['boolean'],
            'nota_interna' => ['boolean'],
            'descuento_max' => ['required', 'numeric', 'min:0', 'max:100'],
        ], [], ['descuento_max' => 'descuento máximo']);

        $empresa->update($v);
        $this->listo('Reglas del punto de venta guardadas.');
    }

    public function guardarIgv(): void
    {
        $empresa = $this->empresa();
        $this->exigir('configurar', $empresa);
        $this->resetValidation();
        $v = $this->validate([
            'afectacion_defecto' => ['required', Rule::in(array_keys(ComprobanteItem::AFECTACIONES))],
            'regimen_igv' => ['required', Rule::in(array_keys(TasaIgv::disponibles()))],
        ]);

        $empresa->update($v);
        $this->listo('Régimen de IGV guardado. Se aplica a los productos y ventas nuevas; lo ya emitido no cambia.');
    }

    /** Pasa todos los productos de la empresa al régimen guardado. */
    public function aplicarIgvAProductos(): void
    {
        $empresa = $this->empresa();
        $this->exigir('configurar', $empresa);

        $n = $empresa->productos()->where('afectacion', '!=', $empresa->afectacion_defecto)
            ->update(['afectacion' => $empresa->afectacion_defecto]);
        $this->listo("Se actualizaron {$n} ".($n === 1 ? 'producto' : 'productos').' a '.mb_strtolower(ComprobanteItem::AFECTACIONES[$empresa->afectacion_defecto]).'.');
    }

    public function subirLogo(LogoService $logos): void
    {
        $empresa = $this->empresa();
        $this->exigir('configurar', $empresa);
        $this->resetValidation();
        $this->validate(['logo' => ['required', 'file', 'max:'.LogoService::MAX_KB]], [
            'logo.required' => 'Elige la imagen de tu logo.', 'logo.max' => 'El logo puede pesar hasta 2 MB.',
        ]);

        try {
            $logos->guardar($empresa, (string) $this->logo->get());
        } catch (RuntimeException $e) {
            $this->addError('logo', $e->getMessage());

            return;
        } finally {
            $this->logo?->delete();
            $this->logo = null;
        }

        $this->listo('Logo guardado. Ya aparece en tu menú y en el PDF de tus ventas.');
    }

    public function quitarLogo(LogoService $logos): void
    {
        $empresa = $this->empresa();
        $this->exigir('configurar', $empresa);
        $logos->quitar($empresa);
        $this->listo('Logo eliminado.');
    }

    public function guardarMarca(): void
    {
        $empresa = $this->empresa();
        $this->exigir('configurar', $empresa);
        $this->resetValidation();
        $this->color = mb_strtolower(trim($this->color));
        $v = $this->validate([
            'color' => ['nullable', 'regex:/^#[0-9a-f]{6}$/', function ($a, $valor, $fallar) {
                if (preg_match('/^#[0-9a-f]{6}$/', (string) $valor) && LogoService::contrasteConBlanco($valor) < 4.5) {
                    $fallar('Ese color es muy claro: el texto blanco no se leería encima. Elige uno más oscuro.');
                }
            }],
            'ticket_ancho' => ['required', Rule::in([58, 80])],
            'ticket_pie' => ['nullable', 'string', 'max:200'],
        ], ['color.regex' => 'El color debe tener el formato #163a73.']);

        $empresa->update(['color' => $v['color'] ?: null, 'ticket_ancho' => (int) $v['ticket_ancho'], 'ticket_pie' => trim((string) $v['ticket_pie']) ?: null]);
        $this->listo('Personalización guardada.');
    }

    public function revisar(PruebaConexion $prueba): void
    {
        $this->revision = $prueba->ejecutar($this->empresa());
    }

    public function pasarAProduccion(EmpresaService $servicio): void
    {
        $this->exigir('configurar', $this->empresa());

        try {
            $servicio->pasarAProduccion($this->empresa());
        } catch (RuntimeException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->revision = null;
        $this->listo('La empresa ahora emite en PRODUCCIÓN. Los comprobantes tienen validez tributaria.');
    }

    public function render()
    {
        $empresa = $this->empresa();

        return view('livewire.empresas.configurar', [
            'empresa' => $empresa,
            'pasos' => $empresa->pasos(),
            'puedeConfigurar' => $this->puede('configurar', $empresa),
            'puedeCambiarPos' => $this->puede('cambiar_pos', $empresa),
            'motivoPos' => $this->seccion === 'venta' ? app(EmpresaService::class)->motivoNoPos($empresa->cuenta, 'market') : null,
            'rubroFijo' => $this->seccion === 'venta' ? app(EmpresaService::class)->motivoRubroFijo($empresa) : null,
            'regimenes' => $this->seccion === 'venta' ? TasaIgv::disponibles() : [],
            'productosDistintos' => $this->seccion === 'venta' ? $empresa->productos()->where('afectacion', '!=', $empresa->afectacion_defecto)->count() : 0,
            'verPlan' => ! auth()->user()->limitadoPorEmpresa(),
            'filasSeries' => $empresa->series()->orderBy('ambiente')->orderBy('tipo_doc')->get(),
        ]);
    }
}
