<?php

namespace App\Modules\Fuel\Exceptions;

use App\Shared\Exceptions\DomainException;

/** Ya hay una sincronización de la flota corriendo: no se lanzan dos a la vez. */
final class FleetSyncInProgressException extends DomainException
{
    public function __construct()
    {
        parent::__construct('Ya hay una sincronización de la flota en curso. Espera a que termine.');
    }

    public function errorCode(): string
    {
        return 'FLEET_SYNC_IN_PROGRESS';
    }

    public function status(): int
    {
        return 409;
    }
}
