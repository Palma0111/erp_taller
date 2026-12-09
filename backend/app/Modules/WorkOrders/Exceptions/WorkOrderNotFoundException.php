<?php

namespace App\Modules\WorkOrders\Exceptions;

use App\Shared\Exceptions\DomainException;

final class WorkOrderNotFoundException extends DomainException
{
    public function __construct(public readonly int $workOrderId)
    {
        parent::__construct('Orden de trabajo no encontrada.');
    }

    public function errorCode(): string
    {
        return 'WORK_ORDER_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }
}
