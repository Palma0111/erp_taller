<?php

namespace App\Modules\Fuel\Exceptions;

use App\Modules\Fuel\Support\FuelDecimal;
use App\Shared\Exceptions\DomainException;

/**
 * La existencia pasaría la capacidad del tanque: con una entrada que no cabe,
 * con una medición mayor que la capacidad o con una capacidad nueva menor que
 * lo que ya hay, o al devolver los galones de un despacho anulado. Va ligado
 * al campo que lo provocó.
 */
final class TankOverCapacityException extends DomainException
{
    private function __construct(
        string $message,
        public readonly string $field,
        public readonly string $capacity,
        public readonly string $stock,
    ) {
        parent::__construct($message);
    }

    public static function forEntry(string $tankName, string $capacity, string $stock, string $gallons): self
    {
        $free = FuelDecimal::subtractGallons($capacity, $stock);

        return new self(sprintf(
            'No caben %s galones en el tanque «%s»: tiene %s de %s y le caben %s.',
            FuelDecimal::readable($gallons),
            $tankName,
            FuelDecimal::readable($stock),
            FuelDecimal::readable($capacity),
            FuelDecimal::readable($free),
        ), 'gallons', $capacity, $stock);
    }

    public static function forMeasurement(string $tankName, string $capacity, string $stock, string $measured): self
    {
        return new self(sprintf(
            'La medición de %s galones pasa la capacidad del tanque «%s» (%s). Si la capacidad está mal, corrígela primero.',
            FuelDecimal::readable($measured),
            $tankName,
            FuelDecimal::readable($capacity),
        ), 'measured_stock', $capacity, $stock);
    }

    public static function forVoid(string $tankName, string $capacity, string $stock, string $gallons): self
    {
        return new self(sprintf(
            'Los %s galones del despacho ya no caben en el tanque «%s»: tiene %s de %s. Mide el tanque y ajústalo antes de anular.',
            FuelDecimal::readable($gallons),
            $tankName,
            FuelDecimal::readable($stock),
            FuelDecimal::readable($capacity),
        ), 'dispatch', $capacity, $stock);
    }

    public static function forCapacity(string $tankName, string $capacity, string $stock): self
    {
        return new self(sprintf(
            'La capacidad no puede ser menor que lo que ya tiene el tanque «%s»: %s galones.',
            $tankName,
            FuelDecimal::readable($stock),
        ), 'capacity', $capacity, $stock);
    }

    public function errorCode(): string
    {
        return 'TANK_OVER_CAPACITY';
    }

    public function status(): int
    {
        return 422;
    }

    /**
     * Con la capacidad y la existencia, para que el frontend muestre cuánto cabe.
     *
     * @return list<array{field: string, message: string, capacity: string, stock: string}>
     */
    public function details(): array
    {
        return [[
            'field' => $this->field,
            'message' => $this->getMessage(),
            'capacity' => $this->capacity,
            'stock' => $this->stock,
        ]];
    }
}
