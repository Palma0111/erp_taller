<?php

namespace App\Modules\Fuel\Enums;

/** Cómo quedó el rendimiento de un vehículo frente al esperado. */
enum EfficiencyStatus: string
{
    case InRange = 'in_range';
    case Below = 'below';
    case Above = 'above';

    /** Le falta el rendimiento esperado, o no tuvo con qué medirse. */
    case Unknown = 'unknown';

    public function isOutOfRange(): bool
    {
        return $this === self::Below || $this === self::Above;
    }

    /** Nombre en español para mostrarlo. */
    public function label(): string
    {
        return match ($this) {
            self::InRange => 'En rango',
            self::Below => 'Bajo lo esperado',
            self::Above => 'Sobre lo esperado',
            self::Unknown => 'Sin comparar',
        };
    }
}
