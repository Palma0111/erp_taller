<?php

namespace App\Modules\Fuel\Services;

use App\Modules\Fuel\Enums\FuelDispatchSource;
use App\Modules\Fuel\Exceptions\DispatchVoidedException;
use App\Modules\Fuel\Exceptions\DriverInactiveException;
use App\Modules\Fuel\Exceptions\ExceedsTankCapacityException;
use App\Modules\Fuel\Exceptions\FleetVehicleInactiveException;
use App\Modules\Fuel\Exceptions\FleetVehicleNotFoundException;
use App\Modules\Fuel\Exceptions\FuelDispatchNotFoundException;
use App\Modules\Fuel\Exceptions\FuelTankInactiveException;
use App\Modules\Fuel\Exceptions\FuelTankNotFoundException;
use App\Modules\Fuel\Exceptions\FuelTypeMismatchException;
use App\Modules\Fuel\Exceptions\InsufficientFuelException;
use App\Modules\Fuel\Exceptions\MileageBelowLastException;
use App\Modules\Fuel\Exceptions\MileageJumpException;
use App\Modules\Fuel\Exceptions\TankOverCapacityException;
use App\Modules\Fuel\Exceptions\VoidWindowClosedException;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\Fuel\Models\FuelDispatch;
use App\Modules\Fuel\Repositories\FuelDispatchRepository;
use App\Modules\Fuel\Support\DispatchResult;
use App\Modules\Fuel\Support\EfficiencyRange;
use App\Modules\Fuel\Support\FuelDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Despachos de combustible a la flota. Cada despacho bloquea el tanque y el
 * vehículo, revisa las reglas con la existencia y el kilometraje vigentes, y
 * guarda el despacho y su movimiento en la misma transacción.
 */
class FuelDispatchService
{
    public function __construct(
        private readonly FuelDispatchRepository $dispatches,
        private readonly FuelStockService $stock,
    ) {}

    /**
     * Un kilometraje que sube más de fuel.max_distance km desde el último
     * registrado solo se guarda con odometer_confirmed.
     *
     * @param  array{fuel_tank_id: int, fleet_vehicle_id: int, driver_id: int, gallons: string, odometer: int, odometer_confirmed?: bool, meter_start?: ?string, meter_end?: ?string}  $data
     *
     * @throws FuelTankNotFoundException
     * @throws FuelTankInactiveException
     * @throws FleetVehicleNotFoundException
     * @throws FleetVehicleInactiveException
     * @throws DriverInactiveException
     * @throws FuelTypeMismatchException
     * @throws ExceedsTankCapacityException
     * @throws MileageBelowLastException
     * @throws MileageJumpException
     * @throws InsufficientFuelException
     */
    public function dispatch(array $data, int $userId): DispatchResult
    {
        $gallons = FuelDecimal::gallons($data['gallons']);
        if (FuelDecimal::compareGallons($gallons, '0') <= 0) {
            throw new InvalidArgumentException('Los galones de un despacho deben ser más que cero.');
        }

        return DB::transaction(function () use ($data, $gallons, $userId): DispatchResult {
            $tank = $this->stock->lockForDispatch($data['fuel_tank_id']);
            $vehicle = $this->dispatches->findVehicleForUpdate($data['fleet_vehicle_id'])
                ?? throw new FleetVehicleNotFoundException($data['fleet_vehicle_id']);

            if (! $vehicle->is_active) {
                throw new FleetVehicleInactiveException($vehicle->plate);
            }

            $driver = $this->dispatches->findDriver($data['driver_id'])
                ?? throw new InvalidArgumentException("El conductor {$data['driver_id']} no existe.");

            if (! $driver->is_active) {
                throw new DriverInactiveException($driver->name);
            }

            if ($tank->fuel_type !== $vehicle->fuel_type) {
                throw new FuelTypeMismatchException($tank->name, $tank->fuel_type, $vehicle->plate, $vehicle->fuel_type);
            }

            $capacity = $vehicle->tankCapacity();
            if ($capacity !== null && FuelDecimal::compareGallons($gallons, $capacity) > 0) {
                throw new ExceedsTankCapacityException($vehicle->plate, $capacity);
            }

            $odometer = (int) $data['odometer'];
            $previous = $this->dispatches->lastActiveForVehicle($vehicle->id);
            $lastOdometer = $previous?->odometer ?? $vehicle->odometer;

            if ($lastOdometer !== null && $odometer < $lastOdometer) {
                throw new MileageBelowLastException($vehicle->plate, $lastOdometer);
            }

            $maxDistance = (int) config('fuel.max_distance');
            if ($lastOdometer !== null && $odometer - $lastOdometer > $maxDistance && ! ($data['odometer_confirmed'] ?? false)) {
                throw new MileageJumpException($vehicle->plate, $lastOdometer, $odometer, $maxDistance);
            }

            $distance = $previous === null ? null : $odometer - $previous->odometer;
            $kmPerGallon = $distance === null ? null : FuelDecimal::kmPerGallon($distance, $gallons);

            $dispatch = $this->dispatches->create([
                'fuel_tank_id' => $tank->id,
                'fleet_vehicle_id' => $vehicle->id,
                'driver_id' => $driver->id,
                'gallons' => $gallons,
                'odometer' => $odometer,
                'provider_odometer' => $vehicle->odometer,
                'distance' => $distance,
                'km_per_gallon' => $kmPerGallon,
                'meter_start' => isset($data['meter_start']) ? FuelDecimal::gallons($data['meter_start']) : null,
                'meter_end' => isset($data['meter_end']) ? FuelDecimal::gallons($data['meter_end']) : null,
                'unit_cost' => $tank->average_cost,
                'total' => FuelDecimal::total($gallons, $tank->average_cost),
                'source' => FuelDispatchSource::Manual,
                'dispatched_by' => $userId,
                'dispatched_at' => CarbonImmutable::now(),
            ]);

            $this->stock->takeForDispatch($tank, $dispatch, $userId);

            return new DispatchResult(
                $this->get($dispatch->id),
                array_values(array_filter([$this->efficiencyWarning($vehicle, $kmPerGallon)])),
            );
        });
    }

    /**
     * Anula el despacho y devuelve sus galones al tanque. Solo el mismo día,
     * en la zona horaria del taller, y una sola vez.
     *
     * @throws FuelDispatchNotFoundException
     * @throws DispatchVoidedException
     * @throws VoidWindowClosedException
     * @throws TankOverCapacityException
     */
    public function void(int $id, string $reason, int $userId): FuelDispatch
    {
        DB::transaction(function () use ($id, $reason, $userId): void {
            $dispatch = $this->dispatches->findForUpdate($id) ?? throw new FuelDispatchNotFoundException($id);

            if ($dispatch->isVoided()) {
                throw new DispatchVoidedException($dispatch->id);
            }

            if (! $dispatch->isWithinVoidWindow()) {
                throw new VoidWindowClosedException($dispatch->id, $dispatch->workshopDate()->format('d/m/Y'));
            }

            $this->stock->returnForVoid($dispatch, $userId);
            $this->dispatches->markVoided($dispatch, $userId, $reason, CarbonImmutable::now());
        });

        return $this->get($id);
    }

    /**
     * @throws FuelDispatchNotFoundException
     */
    public function get(int $id): FuelDispatch
    {
        return $this->dispatches->find($id) ?? throw new FuelDispatchNotFoundException($id);
    }

    /**
     * Las fechas son días del taller, desde y hasta incluidos.
     *
     * @return LengthAwarePaginator<int, FuelDispatch>
     */
    public function list(
        int $perPage,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $fleetVehicleId = null,
        ?int $driverId = null,
        ?int $tankId = null,
        ?bool $voided = null,
        bool $unusualReadings = false,
    ): LengthAwarePaginator {
        $timezone = (string) config('workshop.timezone');

        return $this->dispatches->paginate(
            $perPage,
            $fromDate === null ? null : CarbonImmutable::parse($fromDate, $timezone)->startOfDay(),
            $toDate === null ? null : CarbonImmutable::parse($toDate, $timezone)->startOfDay()->addDay(),
            $fleetVehicleId,
            $driverId,
            $tankId,
            $voided,
            $unusualReadings,
        );
    }

    /**
     * Aviso si el rendimiento se sale del rango esperado del vehículo. Sin
     * rendimiento esperado o sin despacho anterior, no hay con qué comparar.
     *
     * @return array{code: string, message: string, km_per_gallon: string, expected: string, min: string, max: string}|null
     */
    private function efficiencyWarning(FleetVehicle $vehicle, ?string $kmPerGallon): ?array
    {
        $expected = $vehicle->expected_km_per_gallon;

        if ($kmPerGallon === null || $expected === null) {
            return null;
        }

        $range = EfficiencyRange::around($expected);

        if ($range->compare($kmPerGallon) === 0) {
            return null;
        }

        return [
            'code' => 'EFFICIENCY_OUT_OF_RANGE',
            'message' => sprintf(
                'El rendimiento de %s km/gal está fuera del rango esperado para el vehículo %s: de %s a %s km/gal (±%d %% de %s). El despacho se guardó igual.',
                FuelDecimal::readable($kmPerGallon),
                $vehicle->plate,
                FuelDecimal::readable($range->min),
                FuelDecimal::readable($range->max),
                $range->tolerance,
                FuelDecimal::readable($expected),
            ),
            'km_per_gallon' => $kmPerGallon,
            'expected' => $expected,
            'min' => $range->min,
            'max' => $range->max,
        ];
    }
}
