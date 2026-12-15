<?php

namespace App\Modules\Fuel\Exceptions;

use App\Modules\Fuel\Support\FuelDecimal;
use App\Shared\Exceptions\DomainException;

/** El despacho dejaría el tanque en negativo. */
final class InsufficientFuelException extends DomainException
{
    public function __construct(
        public readonly string $tankName,
        public readonly string $available,
        public readonly string $requested,
    ) {
        parent::__construct(sprintf(
            'No alcanza el combustible del tanque «%s»: hay %s galones y se piden %s.',
            $tankName,
            FuelDecimal::readable($available),
            FuelDecimal::readable($requested),
        ));
    }

    public function errorCode(): string
    {
        return 'INSUFFICIENT_FUEL';
    }

    public function status(): int
    {
        return 409;
    }

    /**
     * @return list<array{field: string, message: string, available: string}>
     */
    public function details(): array
    {
        return [['field' => 'gallons', 'message' => $this->getMessage(), 'available' => $this->available]];
    }
}
