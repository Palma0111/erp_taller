<?php

namespace App\Modules\Settings\Support;

/**
 * NIT y NRC se escriben con guiones o espacios (0614-123456-102-3, 12345-6)
 * y se guardan solo con sus dígitos, como los pide Hacienda en los DTE.
 */
final class TaxIdNormalizer
{
    /** Quita guiones y espacios; cualquier otro carácter se deja para que la validación lo rechace. */
    public static function normalize(string $value): string
    {
        return str_replace(['-', ' '], '', trim($value));
    }
}
