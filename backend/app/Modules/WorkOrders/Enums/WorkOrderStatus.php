<?php

namespace App\Modules\WorkOrders\Enums;

use App\Modules\Auth\Enums\Permission;

/**
 * Estados de una orden de trabajo. El valor es el que se guarda en
 * work_orders.status.
 *
 * recibida → en proceso o cancelada; en proceso → terminada o cancelada;
 * terminada → entregada. Entregada y cancelada son finales.
 */
enum WorkOrderStatus: string
{
    case Received = 'received';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    /**
     * Estados a los que se puede pasar desde este.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Received => [self::InProgress, self::Cancelled],
            self::InProgress => [self::Completed, self::Cancelled],
            self::Completed => [self::Delivered],
            self::Delivered, self::Cancelled => [],
        };
    }

    /**
     * Permiso para pasar una orden a este estado. Iniciar y terminar es parte
     * del trabajo; entregar y cancelar cierran la orden.
     */
    public function permissionToMoveHere(): Permission
    {
        return match ($this) {
            self::InProgress, self::Completed => Permission::WorkOrdersProgress,
            self::Delivered, self::Cancelled => Permission::WorkOrdersClose,
            // Nunca es un destino válido; la regla de transiciones lo rechaza.
            self::Received => Permission::WorkOrdersManage,
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /** Abierta: el vehículo está en el taller. Solo puede haber una por vehículo. */
    public function isOpen(): bool
    {
        return $this === self::Received || $this === self::InProgress;
    }

    /**
     * Valores guardados de los estados abiertos, para filtrar en la base.
     *
     * @return list<string>
     */
    public static function openValues(): array
    {
        return array_values(array_map(
            fn (self $status): string => $status->value,
            array_filter(self::cases(), fn (self $status): bool => $status->isOpen()),
        ));
    }

    /**
     * Valores guardados de los estados que aún no se entregan ni se cancelan:
     * recibida, en proceso y terminada. Son los que pueden estar atrasados.
     *
     * @return list<string>
     */
    public static function notFinalValues(): array
    {
        return array_values(array_map(
            fn (self $status): string => $status->value,
            array_filter(self::cases(), fn (self $status): bool => ! $status->isFinal()),
        ));
    }

    /** Las líneas solo se agregan, editan o quitan mientras se trabaja en la orden. */
    public function allowsItemChanges(): bool
    {
        return $this->isOpen();
    }

    /** Entregada o cancelada: ya no admite cambios. */
    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /**
     * Columna donde se guarda la fecha en que la orden llegó a este estado.
     * Recibida no tiene: su fecha es created_at.
     */
    public function timestampColumn(): ?string
    {
        return match ($this) {
            self::Received => null,
            self::InProgress => 'started_at',
            self::Completed => 'completed_at',
            self::Delivered => 'delivered_at',
            self::Cancelled => 'cancelled_at',
        };
    }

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
