<?php

namespace App\Modules\WorkOrders\Exceptions;

use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Shared\Exceptions\DomainException;

final class WorkOrderItemsLockedException extends DomainException
{
    public function __construct(
        public readonly int $workOrderId,
        public readonly WorkOrderStatus $orderStatus,
    ) {
        parent::__construct(sprintf(
            'La orden está %s: sus líneas solo se cambian mientras está recibida o en proceso.',
            mb_strtolower($orderStatus->label()),
        ));
    }

    public function errorCode(): string
    {
        return 'WORK_ORDER_ITEMS_LOCKED';
    }

    public function status(): int
    {
        return 409;
    }
}
