<?php

namespace App\Modules\WorkOrders\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * Una línea no cambia de producto ni de tipo: así su salida y su devolución
 * quedan claras en el historial. Para usar otro producto se quita la línea y
 * se agrega otra.
 */
final class ItemProductLockedException extends DomainException
{
    public function __construct(public readonly int $itemId)
    {
        parent::__construct('Una línea no cambia de producto ni de tipo: quítala y agrega otra.');
    }

    public function errorCode(): string
    {
        return 'ITEM_PRODUCT_LOCKED';
    }

    public function status(): int
    {
        return 409;
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    public function details(): array
    {
        return [['field' => 'product_id', 'message' => $this->getMessage()]];
    }
}
