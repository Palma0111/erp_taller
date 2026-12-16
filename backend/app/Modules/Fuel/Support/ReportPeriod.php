<?php

namespace App\Modules\Fuel\Support;

use Carbon\CarbonImmutable;

/**
 * Período de un reporte: dos días del taller, incluidos. Para consultar la
 * base, que está en UTC, da el instante en que empieza el primero y aquel en
 * que termina el último (ya fuera del período).
 */
final readonly class ReportPeriod
{
    public CarbonImmutable $start;

    public CarbonImmutable $end;

    public function __construct(public string $from, public string $to)
    {
        $timezone = (string) config('workshop.timezone');
        $database = (string) config('app.timezone');

        $this->start = CarbonImmutable::parse($from, $timezone)->startOfDay()->setTimezone($database);
        $this->end = CarbonImmutable::parse($to, $timezone)->startOfDay()->addDay()->setTimezone($database);
    }
}
