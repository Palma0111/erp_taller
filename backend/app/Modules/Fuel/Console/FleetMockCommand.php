<?php

namespace App\Modules\Fuel\Console;

use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Support\FleetMockStore;
use Illuminate\Console\Command;

/**
 * Cambia los datos del proveedor simulado de la flota para probar la
 * sincronización: altas, cambios, bajas, registros inválidos y caídas.
 *
 * Solo funciona con FLEET_PROVIDER=fake, así que nunca toca datos reales.
 */
class FleetMockCommand extends Command
{
    /** Acciones que acepta, en el orden en que se muestran. */
    public const ACTIONS = ['agregar', 'modificar', 'retirar', 'invalido', 'caida', 'reiniciar'];

    protected $signature = 'fleet:mock
        {accion : agregar, modificar, retirar, invalido, caida o reiniciar}
        {--conductor : La acción es sobre un conductor en lugar de un vehículo}
        {--id= : Identificador externo (external_id) del registro que se modifica o se retira}';

    protected $description = 'Simula cambios en la API de la flota (solo con FLEET_PROVIDER=fake)';

    /** Datos de los vehículos que se agregan, por turno. */
    private const NEW_VEHICLES = [
        ['brand' => 'Isuzu', 'model' => 'D-Max', 'fuel_type' => FuelType::Diesel, 'tank_capacity' => '20.000'],
        ['brand' => 'Hyundai', 'model' => 'Accent', 'fuel_type' => FuelType::Regular, 'tank_capacity' => '11.900'],
        ['brand' => 'Toyota', 'model' => 'RAV4', 'fuel_type' => FuelType::Special, 'tank_capacity' => '14.500'],
    ];

    public function handle(): int
    {
        if (config('fleet.provider') !== 'fake') {
            $this->error('fleet:mock solo funciona con FLEET_PROVIDER=fake: no toca datos de un proveedor real.');

            return self::FAILURE;
        }

        $action = (string) $this->argument('accion');
        if (! in_array($action, self::ACTIONS, true)) {
            $this->error('La acción no es válida. Usa una de estas: '.implode(', ', self::ACTIONS).'.');

            return self::FAILURE;
        }

        $store = FleetMockStore::fromConfig();
        $driver = (bool) $this->option('conductor');

        return match ($action) {
            'agregar' => $driver ? $this->addDriver($store) : $this->addVehicle($store),
            'modificar' => $driver ? $this->modifyDriver($store) : $this->modifyVehicle($store),
            'retirar' => $this->remove($store, $driver),
            'invalido' => $driver ? $this->addInvalidDriver($store) : $this->addInvalidVehicles($store),
            'caida' => $this->markDown($store),
            'reiniciar' => $this->reset($store),
        };
    }

    private function addVehicle(FleetMockStore $store): int
    {
        $vehicles = $store->vehicles();
        $number = $this->nextNumber($vehicles, 'FL');
        $template = self::NEW_VEHICLES[$number % count(self::NEW_VEHICLES)];

        $vehicle = [
            'external_id' => sprintf('FL-%04d', $number),
            'plate' => sprintf('P%06d', 900000 + $number),
            'brand' => $template['brand'],
            'model' => $template['model'],
            'year' => 2024,
            'fuel_type' => $template['fuel_type']->value,
            'tank_capacity' => $template['tank_capacity'],
            'odometer' => 1500,
            'driver_external_id' => null,
            'active' => true,
        ];
        $vehicles[] = $vehicle;
        $store->saveVehicles($vehicles);

        $this->info("Vehículo agregado: {$vehicle['external_id']}, placa {$vehicle['plate']}, {$vehicle['brand']} {$vehicle['model']} ({$template['fuel_type']->label()}).");

        return self::SUCCESS;
    }

    private function addDriver(FleetMockStore $store): int
    {
        $drivers = $store->drivers();
        $number = $this->nextNumber($drivers, 'CD');

        $driver = [
            'external_id' => sprintf('CD-%04d', $number),
            'name' => sprintf('Conductor de prueba %d', $number),
            'license_number' => sprintf('LIC-9000-%06d', $number),
            'active' => true,
        ];
        $drivers[] = $driver;
        $store->saveDrivers($drivers);

        $this->info("Conductor agregado: {$driver['external_id']}, {$driver['name']}.");

        return self::SUCCESS;
    }

    /** Suma 250 km al odómetro y le asigna el siguiente conductor activo. */
    private function modifyVehicle(FleetMockStore $store): int
    {
        $vehicles = $store->vehicles();
        $index = $this->findIndex($vehicles, 'vehículo');
        if ($index === null) {
            return self::FAILURE;
        }

        $vehicle = $vehicles[$index];
        $odometer = is_int($vehicle['odometer'] ?? null) ? $vehicle['odometer'] : 0;
        $vehicle['odometer'] = $odometer + 250;
        $vehicle['driver_external_id'] = $this->nextActiveDriver($store->drivers(), $vehicle['driver_external_id'] ?? null);
        $vehicles[$index] = $vehicle;
        $store->saveVehicles($vehicles);

        $driver = $vehicle['driver_external_id'] ?? 'ninguno';
        $this->info("Vehículo {$vehicle['external_id']} modificado: odómetro {$vehicle['odometer']} km, conductor asignado {$driver}.");

        return self::SUCCESS;
    }

    /** Le renueva la licencia: cambia su número. */
    private function modifyDriver(FleetMockStore $store): int
    {
        $drivers = $store->drivers();
        $index = $this->findIndex($drivers, 'conductor');
        if ($index === null) {
            return self::FAILURE;
        }

        $driver = $drivers[$index];
        $driver['license_number'] = sprintf('LIC-%04d-%06d', random_int(1000, 9999), random_int(0, 999999));
        $drivers[$index] = $driver;
        $store->saveDrivers($drivers);

        $this->info("Conductor {$driver['external_id']} modificado: licencia nueva {$driver['license_number']}.");

        return self::SUCCESS;
    }

    /** Lo quita de la lista: la sincronización lo desactivará. */
    private function remove(FleetMockStore $store, bool $driver): int
    {
        $records = $driver ? $store->drivers() : $store->vehicles();
        $index = $this->findIndex($records, $driver ? 'conductor' : 'vehículo', last: true);
        if ($index === null) {
            return self::FAILURE;
        }

        $removed = $records[$index]['external_id'] ?? '(sin identificador)';
        array_splice($records, $index, 1);
        $driver ? $store->saveDrivers($records) : $store->saveVehicles($records);

        $this->info(($driver ? 'Conductor' : 'Vehículo')." {$removed} retirado: ya no viene en la API simulada.");

        return self::SUCCESS;
    }

    /** Uno sin placa y otro con un combustible que el ERP no conoce. */
    private function addInvalidVehicles(FleetMockStore $store): int
    {
        $vehicles = $store->vehicles();
        $first = $this->nextNumber($vehicles, 'FL');
        $base = ['brand' => 'Genérico', 'model' => 'Inválido', 'year' => 2020, 'tank_capacity' => '15.000', 'odometer' => 1000, 'driver_external_id' => null, 'active' => true];

        $vehicles[] = ['external_id' => sprintf('FL-%04d', $first), 'plate' => '', 'fuel_type' => FuelType::Diesel->value] + $base;
        $vehicles[] = ['external_id' => sprintf('FL-%04d', $first + 1), 'plate' => sprintf('P%06d', 900000 + $first + 1), 'fuel_type' => 'glp'] + $base;
        $store->saveVehicles($vehicles);

        $this->info(sprintf('Agregados dos vehículos inválidos: FL-%04d sin placa y FL-%04d con combustible «glp».', $first, $first + 1));

        return self::SUCCESS;
    }

    private function addInvalidDriver(FleetMockStore $store): int
    {
        $drivers = $store->drivers();
        $number = $this->nextNumber($drivers, 'CD');
        $drivers[] = ['external_id' => sprintf('CD-%04d', $number), 'name' => '', 'license_number' => null, 'active' => true];
        $store->saveDrivers($drivers);

        $this->info(sprintf('Agregado un conductor inválido: CD-%04d sin nombre.', $number));

        return self::SUCCESS;
    }

    private function markDown(FleetMockStore $store): int
    {
        $store->markDown();
        $this->warn('La API simulada quedó caída: cada sincronización fallará hasta que corras «fleet:mock reiniciar».');

        return self::SUCCESS;
    }

    private function reset(FleetMockStore $store): int
    {
        $store->reset();
        $this->info("Datos iniciales restaurados en {$store->path()}: 15 vehículos y 10 conductores, y la API simulada responde.");

        return self::SUCCESS;
    }

    /**
     * Posición del registro de --id, o sin --id, el primero (o el último).
     *
     * @param  list<array<string, mixed>>  $records
     */
    private function findIndex(array $records, string $noun, bool $last = false): ?int
    {
        $id = $this->option('id');

        if ($id === null || $id === '') {
            if ($records === []) {
                $this->error("No hay ningún {$noun} en la API simulada.");

                return null;
            }

            return $last ? count($records) - 1 : 0;
        }

        foreach ($records as $index => $record) {
            if (($record['external_id'] ?? null) === $id) {
                return $index;
            }
        }

        $this->error("No hay ningún {$noun} con el identificador {$id} en la API simulada.");

        return null;
    }

    /**
     * Siguiente número para un identificador PREFIJO-0000.
     *
     * @param  list<array<string, mixed>>  $records
     */
    private function nextNumber(array $records, string $prefix): int
    {
        $max = 0;
        foreach ($records as $record) {
            if (is_string($record['external_id'] ?? null) && preg_match("/^{$prefix}-(\\d+)$/", $record['external_id'], $match)) {
                $max = max($max, (int) $match[1]);
            }
        }

        return $max + 1;
    }

    /**
     * El conductor activo que sigue al actual en la lista, dando la vuelta.
     *
     * @param  list<array<string, mixed>>  $drivers
     */
    private function nextActiveDriver(array $drivers, mixed $current): ?string
    {
        $active = array_values(array_filter(
            array_map(fn (array $driver): mixed => ($driver['active'] ?? true) ? ($driver['external_id'] ?? null) : null, $drivers),
            fn (mixed $id): bool => is_string($id) && $id !== '',
        ));
        if ($active === []) {
            return null;
        }

        $position = array_search($current, $active, true);

        return $position === false ? $active[0] : $active[($position + 1) % count($active)];
    }
}
