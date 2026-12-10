<?php

namespace App\Modules\Inventory\Exceptions;

use App\Shared\Exceptions\DomainException;

final class ProductNotFoundException extends DomainException
{
    public function __construct(public readonly int $productId)
    {
        parent::__construct('Producto no encontrado.');
    }

    public function errorCode(): string
    {
        return 'PRODUCT_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }
}
