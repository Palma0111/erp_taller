<?php

namespace App\Modules\Inventory\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * La salida dejaría la existencia en negativo. Si la pieza sí está en el
 * taller, primero se registra su entrada.
 */
final class InsufficientStockException extends DomainException
{
    public function __construct(
        public readonly string $productCode,
        public readonly string $available,
        public readonly string $requested,
    ) {
        parent::__construct(sprintf(
            'No alcanza la existencia de %s: hay %s y se necesitan %s.',
            $productCode,
            self::quantity($available),
            self::quantity($requested),
        ));
    }

    public function errorCode(): string
    {
        return 'INSUFFICIENT_STOCK';
    }

    public function status(): int
    {
        return 409;
    }

    /**
     * Ligado a la cantidad, con lo disponible para que el frontend lo muestre.
     *
     * @return list<array{field: string, message: string, available: string}>
     */
    public function details(): array
    {
        return [['field' => 'quantity', 'message' => $this->getMessage(), 'available' => $this->available]];
    }

    /** "3.00" → "3", "1.50" → "1.5": así se lee en el mensaje. */
    private static function quantity(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
