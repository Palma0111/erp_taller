<?php

namespace App\Modules\Fuel\Support;

use App\Modules\Fuel\Models\FuelDispatch;

/**
 * Un despacho recién guardado y sus avisos: reglas que no impiden despachar,
 * como un rendimiento fuera del rango esperado.
 */
final class DispatchResult
{
    /**
     * @param  list<array<string, mixed>>  $warnings
     */
    public function __construct(
        public readonly FuelDispatch $dispatch,
        public readonly array $warnings = [],
    ) {}
}
