<?php

namespace App\Shared\Support;

/**
 * Aritmética decimal exacta para montos, con bcmath. Los valores entran y
 * salen como texto ("19.99"): los flotantes no representan bien 0.1 ni 0.2
 * y acumulan errores al sumar.
 */
final class Decimal
{
    /** Decimales de un monto. */
    public const SCALE = 2;

    /**
     * Producto redondeado a 2 decimales, con la mitad hacia arriba
     * (1.255 → 1.26).
     */
    public static function multiply(string $a, string $b): string
    {
        // Dos factores de 2 decimales dan como mucho 4: el producto es exacto.
        return bcround(bcmul($a, $b, self::SCALE * 2), self::SCALE);
    }

    /**
     * Suma exacta con 2 decimales. Una lista vacía suma 0.00.
     *
     * @param  iterable<string>  $values
     */
    public static function sum(iterable $values): string
    {
        $total = '0';

        foreach ($values as $value) {
            $total = bcadd($total, $value, self::SCALE);
        }

        return bcadd($total, '0', self::SCALE);
    }
}
