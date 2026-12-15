<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Tareas programadas. Corren con `php artisan schedule:run`, que el servidor
| debe ejecutar cada minuto (cron, o el Programador de tareas en Windows).
*/

// Flota y conductores desde el proveedor. El servicio también tiene su propio
// candado, así que un «Sincronizar ahora» a la misma hora no se cruza con esta.
Schedule::command('fleet:sync')->hourly()->withoutOverlapping();
