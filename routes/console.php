<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// SANA-3 (ADR-0024). Materialización diaria de rutas desde plantillas activas y
// publicación automática de las que entran en la ventana de 24h (lock window).
// Ambos comandos son idempotentes: la cadencia exacta (P23) queda por ajustar.
Schedule::command('routes:materialize')->dailyAt('18:00');
Schedule::command('routes:publish-due')->hourly();
