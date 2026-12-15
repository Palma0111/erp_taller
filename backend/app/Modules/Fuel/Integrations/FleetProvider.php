<?php

namespace App\Modules\Fuel\Integrations;

use App\Modules\Fuel\Exceptions\FleetProviderUnavailableException;

/**
 * Fuente de los vehículos de la flota y los conductores: el contrato
 * provisional de la API externa.
 *
 * Devuelve todos los registros tal como llegan, incluidos los que vienen
 * incompletos: decidir qué se omite es de la sincronización, que lo anota en
 * su bitácora (ver FleetVehicleData::problems()).
 *
 * La implementación se elige con FLEET_PROVIDER (config/fleet.php).
 */
interface FleetProvider
{
    /**
     * @return list<FleetVehicleData>
     *
     * @throws FleetProviderUnavailableException
     */
    public function vehicles(): array;

    /**
     * @return list<FleetDriverData>
     *
     * @throws FleetProviderUnavailableException
     */
    public function drivers(): array;
}
