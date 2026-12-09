<?php

namespace App\Modules\WorkOrders\Exceptions;

use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Shared\Exceptions\DomainException;

final class InvalidWorkOrderTransitionException extends DomainException
{
    public function __construct(
        public readonly WorkOrderStatus $from,
        public readonly WorkOrderStatus $to,
    ) {
        parent::__construct(sprintf(
            'Una orden %s no puede pasar a %s.',
            mb_strtolower($from->label()),
            mb_strtolower($to->label()),
        ));
    }

    public function errorCode(): string
    {
        return 'WORK_ORDER_INVALID_TRANSITION';
    }

    public function status(): int
    {
        return 409;
    }
}
