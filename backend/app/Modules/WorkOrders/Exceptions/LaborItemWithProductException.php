<?php

namespace App\Modules\WorkOrders\Exceptions;

use App\Shared\Exceptions\DomainException;

final class LaborItemWithProductException extends DomainException
{
    public function __construct()
    {
        parent::__construct('La mano de obra no lleva producto del inventario.');
    }

    public function errorCode(): string
    {
        return 'LABOR_ITEM_WITH_PRODUCT';
    }

    public function status(): int
    {
        return 422;
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    public function details(): array
    {
        return [['field' => 'product_id', 'message' => $this->getMessage()]];
    }
}
