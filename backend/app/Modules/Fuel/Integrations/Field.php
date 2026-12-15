<?php

namespace App\Modules\Fuel\Integrations;

/**
 * Lectura tolerante de los campos que manda el proveedor de la flota. Un
 * valor que no se puede leer pasa a null, en lugar de tumbar todo el registro.
 *
 * @internal
 */
final class Field
{
    /** Decimales de los galones. */
    public const GALLONS_SCALE = 3;

    /** Texto sin espacios a los lados; vacío o no textual → null. */
    public static function text(mixed $value): ?string
    {
        if (is_int($value)) {
            $value = (string) $value;
        }
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    public static function positiveInt(mixed $value): ?int
    {
        $int = self::int($value);

        return $int !== null && $int > 0 ? $int : null;
    }

    public static function nonNegativeInt(mixed $value): ?int
    {
        $int = self::int($value);

        return $int !== null && $int >= 0 ? $int : null;
    }

    /**
     * Galones mayores que cero, como texto con 3 decimales, redondeado con la
     * mitad hacia arriba ("21" → "21.000", "13.2085" → "13.209").
     */
    public static function gallons(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }
        if (! is_string($value) || ! preg_match('/^\d+(\.\d+)?$/', trim($value))) {
            return null;
        }

        $gallons = bcround(trim($value), self::GALLONS_SCALE);

        return bccomp($gallons, '0', self::GALLONS_SCALE) > 0
            ? bcadd($gallons, '0', self::GALLONS_SCALE)
            : null;
    }

    /** true o false; también 1/0 y "true"/"false". Otro valor → true. */
    public static function boolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true;
    }

    private static function int(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^\d+$/', trim($value))) {
            return (int) trim($value);
        }

        return null;
    }
}
