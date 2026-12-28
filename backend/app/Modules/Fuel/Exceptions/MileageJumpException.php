<?php

namespace App\Modules\Fuel\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * El kilometraje sube demasiado desde el último registrado del vehículo: casi
 * siempre está mal escrito, y guardado así impediría los despachos siguientes.
 * Si es correcto, se repite la petición con odometer_confirmed.
 */
final class MileageJumpException extends DomainException
{
    public function __construct(
        public readonly string $plate,
        public readonly int $lastOdometer,
        public readonly int $odometer,
        public readonly int $maxDistance,
    ) {
        parent::__construct(sprintf(
            'El kilometraje sube %s km desde el último registrado del vehículo %s: %s km. Revísalo; si es correcto, confírmalo.',
            number_format($odometer - $lastOdometer, 0, '.', ','),
            $plate,
            number_format($lastOdometer, 0, '.', ','),
        ));
    }

    public function errorCode(): string
    {
        return 'MILEAGE_JUMP';
    }

    public function status(): int
    {
        return 422;
    }

    /**
     * @return list<array{field: string, message: string, last_odometer: int, max_distance: int}>
     */
    public function details(): array
    {
        return [[
            'field' => 'odometer',
            'message' => $this->getMessage(),
            'last_odometer' => $this->lastOdometer,
            'max_distance' => $this->maxDistance,
        ]];
    }
}
