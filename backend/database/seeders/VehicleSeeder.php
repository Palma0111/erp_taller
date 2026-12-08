<?php

namespace Database\Seeders;

use App\Modules\Clients\Models\Client;
use App\Modules\Vehicles\Models\Vehicle;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Reparte los vehículos de forma determinista entre los clientes existentes:
 * siete clientes con dos vehículos, uno con uno y dos sin vehículos. Así hay
 * datos para probar tanto el borrado permitido como el rechazado.
 */
class VehicleSeeder extends Seeder
{
    /** Vehículos por cliente, en orden de id. Suma 15. */
    private const VEHICLES_PER_CLIENT = [2, 2, 2, 2, 2, 2, 2, 1, 0, 0];

    public function run(): void
    {
        $clients = Client::query()->orderBy('id')->limit(count(self::VEHICLES_PER_CLIENT))->get();

        if ($clients->count() < count(self::VEHICLES_PER_CLIENT)) {
            throw new RuntimeException('VehicleSeeder necesita '.count(self::VEHICLES_PER_CLIENT).' clientes; ejecuta antes ClientSeeder.');
        }

        foreach ($clients as $index => $client) {
            Vehicle::factory()
                ->count(self::VEHICLES_PER_CLIENT[$index])
                ->for($client)
                ->create();
        }
    }
}
