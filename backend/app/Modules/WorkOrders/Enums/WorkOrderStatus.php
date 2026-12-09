<?php

namespace App\Modules\WorkOrders\Enums;

/**
 * Estados de una orden de trabajo. El valor es el que se guarda en
 * work_orders.status. Las transiciones permitidas se definen en el módulo.
 */
enum WorkOrderStatus: string
{
    case Received = 'received';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    /** Nombre en español para mostrarlo. */
    public function label(): string
    {
        return match ($this) {
            self::Received => 'Recibida',
            self::InProgress => 'En proceso',
            self::Completed => 'Terminada',
            self::Delivered => 'Entregada',
            self::Cancelled => 'Cancelada',
        };
    }
}
