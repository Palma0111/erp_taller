<?php

namespace App\Modules\Fuel\Support;

/**
 * Rango normal de rendimiento alrededor del esperado de un vehículo, según la
 * tolerancia configurada. Lo usan el aviso del despacho y el reporte.
 */
final readonly class EfficiencyRange
{
    private function __construct(
        public string $expected,
        public int $tolerance,
        public string $min,
        public string $max,
    ) {}

    public static function around(string $expected): self
    {
        $tolerance = (int) config('fuel.efficiency_tolerance');

        return new self(
            $expected,
            $tolerance,
            FuelDecimal::percentOf($expected, -$tolerance),
            FuelDecimal::percentOf($expected, $tolerance),
        );
    }

    /** -1 si está por debajo del rango, 0 si está dentro (con los bordes), 1 si está por encima. */
    public function compare(string $kmPerGallon): int
    {
        return match (true) {
            bccomp($kmPerGallon, $this->min, FuelDecimal::KM_PER_GALLON) < 0 => -1,
            bccomp($kmPerGallon, $this->max, FuelDecimal::KM_PER_GALLON) > 0 => 1,
            default => 0,
        };
    }
}
