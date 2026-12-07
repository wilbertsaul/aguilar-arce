<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // `throttle:N,1` comparte un solo contador por IP entre todas las rutas;
        // estos limitadores con nombre llevan cada uno su propio contador, para
        // que el sondeo del estado del listado no agote el de la descarga.
        RateLimiter::for('sunat-listado', fn (Request $r) => Limit::perMinute(5)->by('listado|'.$r->ip()));
        RateLimiter::for('sunat-estado', fn (Request $r) => Limit::perMinute(120)->by('estado|'.$r->ip()));
        RateLimiter::for('sunat-muestra', fn (Request $r) => Limit::perMinute(5)->by('muestra|'.$r->ip()));
    }
}
