<?php

namespace App\Modules\Fuel\Integrations;

use App\Modules\Fuel\Exceptions\FleetProviderUnavailableException;
use App\Modules\Fuel\Support\FleetMockStore;

/**
 * Proveedor simulado de la flota, para trabajar sin la API real
 * (FLEET_PROVIDER=fake).
 *
 * Lee los JSON de FleetMockStore en cada llamada, así que lo que cambie el
 * comando fleet:mock se ve en la siguiente sincronización. Con la marca de
 * caída, responde como un proveedor que no contesta.
 */
final class FakeFleetProvider implements FleetProvider
{
    public function __construct(private readonly FleetMockStore $store) {}

    public function vehicles(): array
    {
        $this->failIfDown();

        return array_map(FleetVehicleData::fromArray(...), $this->store->vehicles());
    }

    public function drivers(): array
    {
        $this->failIfDown();

        return array_map(FleetDriverData::fromArray(...), $this->store->drivers());
    }

    private function failIfDown(): void
    {
        if ($this->store->isDown()) {
            throw new FleetProviderUnavailableException('no respondió (caída simulada con fleet:mock caida).');
        }
    }
}
