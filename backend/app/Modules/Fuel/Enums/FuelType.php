<?php

namespace App\Modules\Fuel\Enums;

/**
 * Tipo de combustible de un vehículo de la flota o de un tanque. El valor es
 * el que se guarda en la base y el que manda el proveedor de la flota.
 */
enum FuelType: string
{
    case Diesel = 'diesel';
    case Regular = 'regular';
    case Special = 'special';

    /** Nombre en español para mostrarlo. */
    public function label(): string
    {
        return match ($this) {
            self::Diesel => 'Diésel',
            self::Regular => 'Regular',
            self::Special => 'Especial',
        };
    }

    /**
     * Valores guardados, para validar.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $type): string => $type->value, self::cases());
    }
}
