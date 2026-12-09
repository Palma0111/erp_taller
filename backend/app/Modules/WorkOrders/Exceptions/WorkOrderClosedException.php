<?php

namespace App\Modules\WorkOrders\Exceptions;

use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Shared\Exceptions\DomainException;

final class WorkOrderClosedException extends DomainException
{
    public function __construct(
        public readonly int $workOrderId,
        public readonly WorkOrderStatus $orderStatus,
    ) {
        parent::__construct(sprintf('La orden está %s y ya no se puede editar.', mb_strtolower($orderStatus->label())));
    }

    public function errorCode(): string
    {
        return 'WORK_ORDER_CLOSED';
    }

    public function status(): int
    {
        return 409;
    }
}
