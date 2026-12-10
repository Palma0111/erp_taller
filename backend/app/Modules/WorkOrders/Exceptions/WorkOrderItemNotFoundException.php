<?php

namespace App\Modules\WorkOrders\Exceptions;

use App\Shared\Exceptions\DomainException;

final class WorkOrderItemNotFoundException extends DomainException
{
    public function __construct(public readonly int $itemId)
    {
        parent::__construct('Línea de la orden no encontrada.');
    }

    public function errorCode(): string
    {
        return 'WORK_ORDER_ITEM_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }
}
