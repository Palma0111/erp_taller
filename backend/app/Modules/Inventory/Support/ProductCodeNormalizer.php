<?php

namespace App\Modules\Inventory\Support;

/**
 * Forma canónica del código de un producto: sin espacios a los lados y en
 * mayúsculas. A diferencia de la placa, conserva guiones y espacios internos,
 * porque son parte de muchos códigos de fabricante («FIL-123», «90915 YZZD1»).
 */
final class ProductCodeNormalizer
{
    public static function normalize(string $code): string
    {
        return mb_strtoupper(trim($code));
    }
}
