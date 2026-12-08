<?php

namespace App\Modules\Vehicles\Support;

/**
 * Forma canónica de una placa: mayúsculas, sin espacios ni guiones.
 *
 * Es la única regla de normalización del sistema; la usan la validación,
 * el modelo al guardar y la búsqueda.
 */
final class PlateNormalizer
{
    public static function normalize(string $plate): string
    {
        return mb_strtoupper(preg_replace('/[\s\-]+/u', '', $plate) ?? '');
    }
}
