<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Suscripciones: vencimiento y recordatorios de renovación (la renovación es manual).
// En producción necesita el scheduler: php artisan schedule:work (o cron con schedule:run).
Schedule::command('suscripciones:vencer')->hourly()->withoutOverlapping();
Schedule::command('suscripciones:recordar')->dailyAt('09:00')->withoutOverlapping();

// Facturación: reenvío de comprobantes pendientes o con error de envío.
Schedule::command('facturacion:reintentar')->everyTenMinutes()->withoutOverlapping();

// Facturación: tickets de anulaciones (bajas y resúmenes) que SUNAT aún procesa.
Schedule::command('facturacion:tickets')->everyTenMinutes()->withoutOverlapping();

// Comprobante de BYT SOLUTION por pagos de planes (si la función está activa).
// Listas SSCO de SUNAT: solo descarga si el archivo cambió.
Schedule::command('sunat:ssco')->dailyAt('06:30')->withoutOverlapping();

Schedule::command('byt:comprobantes')->hourly()->withoutOverlapping();
