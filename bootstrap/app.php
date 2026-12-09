<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: ['127.0.0.1', '::1', '172.16.0.0/12', '10.0.0.0/8']);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        // Sin sesión, /panel, /app y los pagos llevan al acceso de clientes.
        $middleware->redirectGuestsTo(fn () => route('cliente.login'));
        // Culqi llama al webhook sin sesión ni token CSRF. El webhook no activa
        // nada: el pago se confirma con la respuesta del cargo (/pagos/cobrar).
        $middleware->preventRequestForgery(except: ['webhooks/culqi']);
        $middleware->alias([
            'cliente.activo' => \App\Http\Middleware\ClienteActivo::class,
            'cuenta' => \App\Http\Middleware\TieneCuenta::class,
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
