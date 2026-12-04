<?php

use App\Models\Combustible;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Revisa cada minuto las órdenes vencidas y avisa por correo.
// withoutOverlapping evita que dos ejecuciones se pisen si una tarda más de un minuto
Schedule::command('ordenes:vencer')->everyMinute()->withoutOverlapping();

$scraperPython = env(
    'SCRAPER_PYTHON',
    PHP_OS_FAMILY === 'Windows'
        ? base_path('scraper-combustibles/.venv/Scripts/python.exe')
        : base_path('scraper-combustibles/.venv/bin/python')
);

Schedule::exec($scraperPython . ' ' . base_path('scraper-combustibles/scraper.py') . ' run')
    ->dailyAt('05:00')
    ->withoutOverlapping()
    ->onFailure(fn () => Log::error(
        'El scraper de precios de combustible terminó con error. Revisa el entorno de Python y la tabla scraper_ejecuciones.',
        ['python' => $scraperPython]
    ));

// Los precios oficiales se publican cada semana. Si el último tiene más de 8 días,
// el scraper no está trayendo precios nuevos y las estimaciones usan precios viejos.
Schedule::call(function () {
    $ultimo = Combustible::max('vigente_desde');

    if (! $ultimo || Carbon::parse($ultimo)->lt(now()->subDays(8)->startOfDay())) {
        Log::warning('Los precios de combustible están desactualizados.', ['ultimo_vigente_desde' => $ultimo]);
    }
})->name('combustibles:revisar-vigencia')->dailyAt('06:00');
