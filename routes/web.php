<?php

use App\Http\Controllers\AnulacionArchivoController;
use App\Http\Controllers\AppCuentaController;
use App\Http\Controllers\ArticuloController;
use App\Http\Controllers\ClienteAuthController;
use App\Http\Controllers\ClientePanelController;
use App\Http\Controllers\CompraArchivoController;
use App\Http\Controllers\ConsultoriaController;
use App\Http\Controllers\DescargaSunatController;
use App\Http\Controllers\EmpresaLogoController;
use App\Http\Controllers\FacturadorController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvitacionController;
use App\Http\Controllers\LoteController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\PaqueteController;
use App\Http\Controllers\CotizacionPdfController;
use App\Http\Controllers\PosTicketController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\VentaArchivoController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/facturador', [FacturadorController::class, 'index'])->name('facturador');
Route::post('/facturador/consultar-documento', [FacturadorController::class, 'consultarDocumento'])
    ->middleware('throttle:20,1')
    ->name('facturador.consultar');

Route::get('/paquetes', [PaqueteController::class, 'index'])->name('paquetes');
Route::get('/descarga-sunat', [DescargaSunatController::class, 'index'])->name('descarga-sunat');
Route::post('/descarga-sunat/consultar', [DescargaSunatController::class, 'consultar'])
    ->middleware('throttle:5,1')
    ->name('descarga-sunat.consultar');

// Listado por mes (SIRE) + descarga de 1 comprobante de muestra.
Route::post('/descarga-sunat/listado', [DescargaSunatController::class, 'iniciarListado'])
    ->middleware('throttle:sunat-listado')
    ->name('descarga-sunat.listado.iniciar');
Route::get('/descarga-sunat/listado/{id}', [DescargaSunatController::class, 'estadoListado'])
    ->where('id', '[A-Za-z0-9]{40}')
    ->middleware('throttle:sunat-estado')
    ->name('descarga-sunat.listado.estado');
Route::post('/descarga-sunat/listado/{id}/muestra', [DescargaSunatController::class, 'descargarMuestra'])
    ->where('id', '[A-Za-z0-9]{40}')
    ->middleware('throttle:sunat-muestra')
    ->name('descarga-sunat.listado.muestra');

// Portal del cliente
Route::get('/acceder', [ClienteAuthController::class, 'showLogin'])->name('cliente.login');
Route::post('/acceder', [ClienteAuthController::class, 'login'])->middleware('throttle:10,1')->name('cliente.login.post');
Route::post('/salir', [ClienteAuthController::class, 'logout'])->name('cliente.logout');

Route::middleware(['auth', 'cliente.activo'])->group(function () {
    Route::get('/panel', [ClientePanelController::class, 'panel'])->name('cliente.panel');
    Route::post('/panel/descargar', [ClientePanelController::class, 'descargar'])
        ->middleware('throttle:5,1')
        ->name('cliente.descargar');

    // Lote (descarga masiva por período)
    Route::post('/panel/lote/credenciales', [LoteController::class, 'storeCredenciales'])
        ->name('cliente.lote.credenciales');
    Route::post('/panel/lote/iniciar', [LoteController::class, 'iniciar'])
        ->middleware('throttle:5,1')
        ->name('cliente.lote.iniciar');
    Route::get('/panel/lote/{lote}/estado', [LoteController::class, 'estado'])
        ->name('cliente.lote.estado');
    Route::get('/panel/lote/{lote}/zip', [LoteController::class, 'descargarZip'])
        ->name('cliente.lote.zip');
});

// Pagos (Culqi Checkout Custom: tarjeta / Yape)
Route::middleware('auth')->group(function () {
    Route::post('/pagos/pedido', [PagoController::class, 'crearPedido'])
        ->middleware('throttle:10,1')
        ->name('pagos.pedido');
    Route::post('/pagos/cobrar', [PagoController::class, 'cobrar'])
        ->middleware('throttle:10,1')
        ->name('pagos.cobrar');
});

// Sistema de facturación: planes, autoregistro y verificación de correo
Route::get('/planes', [RegistroController::class, 'planes'])->name('planes');
Route::middleware('guest')->group(function () {
    Route::get('/registro', [RegistroController::class, 'create'])->name('registro');
    Route::post('/registro', [RegistroController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('registro.store');
});
Route::middleware('auth')->group(function () {
    Route::get('/email/verificar', [RegistroController::class, 'aviso'])->name('verification.notice');
    Route::get('/email/verificar/{id}/{hash}', [RegistroController::class, 'verificar'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verificar/reenviar', [RegistroController::class, 'reenviar'])
        ->middleware('throttle:3,1')
        ->name('verification.send');
});

// Invitaciones al equipo de una cuenta (el token va en la URL; en la base solo su hash)
Route::get('/invitacion/{token}', [InvitacionController::class, 'ver'])
    ->middleware('throttle:30,1')->name('invitacion.ver');
Route::post('/invitacion/{token}/aceptar', [InvitacionController::class, 'aceptar'])
    ->middleware(['auth', 'throttle:10,1'])->name('invitacion.aceptar');
Route::post('/invitacion/{token}/registro', [InvitacionController::class, 'registrar'])
    ->middleware(['guest', 'throttle:5,1'])->name('invitacion.registro');

// Aplicación del cliente (Livewire)
Route::middleware(['auth', 'cuenta'])->prefix('app')->name('app.')->group(function () {
    Route::get('/', [AppCuentaController::class, 'inicio'])->name('inicio');
    Route::get('/plan', [AppCuentaController::class, 'plan'])->name('plan');
    Route::get('/empresas', [AppCuentaController::class, 'empresas'])->name('empresas');
    Route::get('/empresas/{empresa}', [AppCuentaController::class, 'empresa'])->whereNumber('empresa')->name('empresas.configurar');
    Route::get('/empresas/{empresa}/logo', EmpresaLogoController::class)
        ->whereNumber('empresa')->name('empresas.logo');
    Route::get('/pos', [AppCuentaController::class, 'pos'])->name('pos');
    Route::get('/pos/caja', [AppCuentaController::class, 'posCaja'])->name('pos.caja');
    Route::get('/pos/ventas', [AppCuentaController::class, 'posVentas'])->name('pos.ventas');
    Route::get('/pos/cotizaciones', [AppCuentaController::class, 'posCotizaciones'])->name('pos.cotizaciones');
    Route::get('/pos/cotizaciones/{cotizacion}/pdf', CotizacionPdfController::class)->whereNumber('cotizacion')->middleware('throttle:30,1')->name('pos.cotizacion.pdf');
    Route::get('/pos/creditos', [AppCuentaController::class, 'posCreditos'])->name('pos.creditos');
    Route::get('/pos/reportes', [AppCuentaController::class, 'posReportes'])->name('pos.reportes');
    Route::get('/almacen', [AppCuentaController::class, 'posAlmacen'])->name('almacen');
    Route::get('/pos/ticket/{venta}', PosTicketController::class)->whereNumber('venta')->middleware('throttle:60,1')->name('pos.ticket');
    Route::get('/ventas', [AppCuentaController::class, 'ventas'])->name('ventas');
    Route::get('/ventas/nueva', [AppCuentaController::class, 'nuevaVenta'])->name('ventas.nueva');
    Route::get('/ventas/anulaciones', [AppCuentaController::class, 'anulaciones'])->name('ventas.anulaciones');
    Route::get('/ventas/anulaciones/{operacion}/{tipo}', AnulacionArchivoController::class)
        ->whereNumber('operacion')->whereIn('tipo', ['xml', 'cdr'])
        ->middleware('throttle:60,1')->name('ventas.anulaciones.archivo');
    Route::get('/compras', [AppCuentaController::class, 'compras'])->name('compras');
    Route::get('/compras/ssco', [AppCuentaController::class, 'ssco'])->name('compras.ssco');
    Route::get('/compras/{item}/{tipo}', [CompraArchivoController::class, 'archivo'])
        ->whereNumber('item')->whereIn('tipo', ['xml', 'cdr', 'pdf'])
        ->middleware('throttle:60,1')->name('compras.archivo');
    Route::get('/compras/lote/{lote}/zip', [CompraArchivoController::class, 'zip'])
        ->whereNumber('lote')->middleware('throttle:10,1')->name('compras.zip');
    Route::get('/compras/lote/{lote}/excel', [CompraArchivoController::class, 'excel'])
        ->whereNumber('lote')->middleware('throttle:20,1')->name('compras.excel');
    Route::get('/clientes', [AppCuentaController::class, 'clientes'])->name('clientes');
    Route::get('/productos', [AppCuentaController::class, 'productos'])->name('productos');
    Route::get('/equipo', [AppCuentaController::class, 'equipo'])->name('equipo');
    Route::get('/ventas/{comprobante}/{tipo}', VentaArchivoController::class)
        ->whereNumber('comprobante')->whereIn('tipo', ['xml', 'cdr', 'pdf'])
        ->middleware('throttle:60,1')->name('ventas.archivo');
});

// Webhook de Culqi (no requiere sesión)
Route::post('/webhooks/culqi', [PagoController::class, 'webhook'])
    ->middleware('throttle:60,1')
    ->name('webhooks.culqi');

Route::get('/blog', [ArticuloController::class, 'blog'])->name('blog');
Route::get('/articulo/{slug}', [ArticuloController::class, 'show'])->name('articulo.show');

Route::get('/consultoria', [ConsultoriaController::class, 'show'])->name('consultoria.show');
Route::post('/consultoria', [ConsultoriaController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('consultoria.store');
