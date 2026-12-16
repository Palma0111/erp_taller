<?php

namespace App\Modules\Fuel\Support;

/**
 * Aritmética exacta del combustible, con bcmath. Los galones llevan 3
 * decimales, y el costo por galón y los totales en dinero, 4; el resto del
 * ERP usa los 2 de App\Shared\Support\Decimal. Los valores entran y salen
 * como texto ("12.345") y se redondean con la mitad hacia arriba, alejándose
 * del cero (1.0005 → 1.001, −1.0005 → −1.001).
 */
final class FuelDecimal
{
    /** Decimales de una cantidad en galones. */
    public const GALLONS = 3;

    /** Decimales del costo por galón y de los totales en dinero. */
    public const MONEY = 4;

    /** Decimales de los pasos intermedios: de sobra para redondear bien al final. */
    private const WORK = 12;

    /** Galones con 3 decimales exactos ("1.5" → "1.500"). */
    public static function gallons(string|int|float $value): string
    {
        return self::round((string) $value, self::GALLONS);
    }

    /** Costo por galón o monto con 4 decimales exactos ("3.5" → "3.5000"). */
    public static function money(string|int|float $value): string
    {
        return self::round((string) $value, self::MONEY);
    }

    /** Total en dinero de unos galones a un costo por galón, con 4 decimales. */
    public static function total(string $gallons, string $unitCost): string
    {
        // 3 + 4 decimales dan como mucho 7: el producto es exacto antes de redondear.
        return self::round(bcmul($gallons, $unitCost, self::GALLONS + self::MONEY), self::MONEY);
    }

    /**
     * Costo promedio ponderado tras una entrada: el valor de lo que había más
     * el de lo que entra, entre los galones que quedan. Un tanque vacío toma
     * el costo de la entrada.
     */
    public static function weightedAverage(string $stock, string $averageCost, string $quantity, string $unitCost): string
    {
        $newStock = bcadd($stock, $quantity, self::GALLONS);

        if (bccomp($stock, '0', self::GALLONS) <= 0 || bccomp($newStock, '0', self::GALLONS) <= 0) {
            return self::money($unitCost);
        }

        $value = bcadd(
            bcmul($stock, $averageCost, self::WORK),
            bcmul($quantity, $unitCost, self::WORK),
            self::WORK,
        );

        return self::round(bcdiv($value, $newStock, self::WORK), self::MONEY);
    }

    /** Decimales del rendimiento en km por galón. */
    public const KM_PER_GALLON = 2;

    /** Km por galón con 2 decimales: la distancia entre los galones. */
    public static function kmPerGallon(int $distance, string $gallons): string
    {
        return self::round(bcdiv((string) $distance, $gallons, self::WORK), self::KM_PER_GALLON);
    }

    /** El valor más o menos un porcentaje, con 2 decimales (30 y −20 → 24.00). */
    public static function percentOf(string $value, int $percentDelta): string
    {
        return self::round(bcdiv(bcmul($value, (string) (100 + $percentDelta), self::WORK), '100', self::WORK), self::KM_PER_GALLON);
    }

    /** Suma exacta de galones. */
    public static function addGallons(string $a, string $b): string
    {
        return bcadd($a, $b, self::GALLONS);
    }

    /** Resta exacta de galones (a − b). */
    public static function subtractGallons(string $a, string $b): string
    {
        return bcsub($a, $b, self::GALLONS);
    }

    /** Suma exacta de dinero del combustible, que ya viene con sus 4 decimales. */
    public static function addMoney(string $a, string $b): string
    {
        return bcadd($a, $b, self::MONEY);
    }

    /** Compara galones: -1 si a < b, 0 si son iguales, 1 si a > b. */
    public static function compareGallons(string $a, string $b): int
    {
        return bccomp($a, $b, self::GALLONS);
    }

    /** "3.000" → "3", "1.500" → "1.5": así se lee en un mensaje. */
    public static function readable(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    private static function round(string $value, int $scale): string
    {
        // bcround no rellena con ceros: bcadd fija los decimales exactos.
        return bcadd(bcround($value, $scale), '0', $scale);
    }
}
