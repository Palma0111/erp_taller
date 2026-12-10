<?php

namespace App\Modules\Inventory\Exceptions;

use App\Shared\Exceptions\DomainException;

final class ProductCodeTakenException extends DomainException
{
    public function __construct(public readonly string $productCode)
    {
        parent::__construct("Ya existe un producto con el código {$productCode}.");
    }

    public function errorCode(): string
    {
        return 'PRODUCT_CODE_TAKEN';
    }

    public function status(): int
    {
        return 409;
    }

    /**
     * Ligado al campo, para mostrarlo junto a él.
     *
     * @return list<array{field: string, message: string}>
     */
    public function details(): array
    {
        return [['field' => 'code', 'message' => $this->getMessage()]];
    }
}
