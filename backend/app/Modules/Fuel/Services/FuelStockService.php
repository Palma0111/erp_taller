<?php

namespace App\Modules\Fuel\Services;

use App\Modules\Fuel\Enums\FuelMovementType;
use App\Modules\Fuel\Exceptions\FuelTankInactiveException;
use App\Modules\Fuel\Exceptions\FuelTankNotFoundException;
use App\Modules\Fuel\Exceptions\TankOverCapacityException;
use App\Modules\Fuel\Models\FuelMovement;
use App\Modules\Fuel\Models\FuelTank;
use App\Modules\Fuel\Repositories\FuelTankRepository;
use App\Modules\Fuel\Support\FuelDecimal;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reglas de existencia de los tanques. La existencia y el costo promedio solo
 * cambian aquí, y siempre con un movimiento en la misma transacción: así la
 * existencia coincide en todo momento con la suma de su historial, nunca
 * queda en negativo y nunca pasa la capacidad.
 *
 * Cada operación bloquea la fila del tanque: dos operaciones simultáneas se
 * esperan en lugar de partir de la misma existencia.
 */
class FuelStockService
{
    public function __construct(private readonly FuelTankRepository $tanks) {}

    /**
     * Llega combustible al tanque. El costo promedio pasa a ser el ponderado
     * entre lo que había y lo que entra.
     *
     * @throws FuelTankNotFoundException
     * @throws FuelTankInactiveException
     * @throws TankOverCapacityException
     */
    public function registerEntry(
        int $tankId,
        string $gallons,
        string $unitCost,
        ?string $supplier,
        ?string $invoiceNumber,
        int $userId,
    ): FuelMovement {
        $gallons = $this->positive($gallons);
        $unitCost = FuelDecimal::money($unitCost);

        if (bccomp($unitCost, '0', FuelDecimal::MONEY) < 0) {
            throw new InvalidArgumentException('El costo por galón no puede ser negativo.');
        }

        return DB::transaction(function () use ($tankId, $gallons, $unitCost, $supplier, $invoiceNumber, $userId): FuelMovement {
            $tank = $this->lockActive($tankId);
            $stockAfter = FuelDecimal::addGallons($tank->stock, $gallons);

            if (FuelDecimal::compareGallons($stockAfter, $tank->capacity) > 0) {
                throw TankOverCapacityException::forEntry($tank->name, $tank->capacity, $tank->stock, $gallons);
            }

            $averageCost = FuelDecimal::weightedAverage($tank->stock, $tank->average_cost, $gallons, $unitCost);

            return $this->move($tank, FuelMovementType::Entry, $gallons, $unitCost, $averageCost, $userId, [
                'supplier' => $supplier,
                'invoice_number' => $invoiceNumber,
            ]);
        });
    }

    /**
     * Corrige la existencia con la medición del tanque y registra la
     * diferencia al costo promedio, que no cambia. Si la medición coincide con
     * la existencia, no registra nada y devuelve null.
     *
     * @throws FuelTankNotFoundException
     * @throws FuelTankInactiveException
     * @throws TankOverCapacityException
     */
    public function adjust(int $tankId, string $measuredStock, string $reason, int $userId): ?FuelMovement
    {
        $measured = FuelDecimal::gallons($measuredStock);

        if (FuelDecimal::compareGallons($measured, '0') < 0) {
            throw new InvalidArgumentException('La existencia medida no puede ser negativa.');
        }

        return DB::transaction(function () use ($tankId, $measured, $reason, $userId): ?FuelMovement {
            $tank = $this->lockActive($tankId);

            if (FuelDecimal::compareGallons($measured, $tank->capacity) > 0) {
                throw TankOverCapacityException::forMeasurement($tank->name, $tank->capacity, $tank->stock, $measured);
            }

            $difference = FuelDecimal::subtractGallons($measured, $tank->stock);

            if (FuelDecimal::compareGallons($difference, '0') === 0) {
                return null;
            }

            return $this->move($tank, FuelMovementType::Adjustment, $difference, $tank->average_cost, $tank->average_cost, $userId, [
                'reason' => $reason,
            ]);
        });
    }

    /**
     * Registra el movimiento con su total y guarda la existencia y el costo
     * promedio que deja.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function move(
        FuelTank $tank,
        FuelMovementType $type,
        string $quantity,
        string $unitCost,
        string $averageCostAfter,
        int $userId,
        array $attributes = [],
    ): FuelMovement {
        $stockAfter = FuelDecimal::addGallons($tank->stock, $quantity);

        $movement = $this->tanks->createMovement($tank, [
            ...$attributes,
            'type' => $type,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'total' => FuelDecimal::total($quantity, $unitCost),
            'stock_after' => $stockAfter,
            'average_cost_after' => $averageCostAfter,
            'created_by' => $userId,
        ]);

        $this->tanks->saveStock($tank, $stockAfter, $averageCostAfter);

        return $movement;
    }

    /**
     * @throws FuelTankNotFoundException
     * @throws FuelTankInactiveException
     */
    private function lockActive(int $tankId): FuelTank
    {
        $tank = $this->tanks->findForUpdate($tankId) ?? throw new FuelTankNotFoundException($tankId);

        if (! $tank->is_active) {
            throw new FuelTankInactiveException($tank->name);
        }

        return $tank;
    }

    /** Las reglas solo reciben galones positivos; la validación de la API los filtra antes. */
    private function positive(string $gallons): string
    {
        $gallons = FuelDecimal::gallons($gallons);

        if (FuelDecimal::compareGallons($gallons, '0') <= 0) {
            throw new InvalidArgumentException('Los galones de una entrada deben ser más que cero.');
        }

        return $gallons;
    }
}
