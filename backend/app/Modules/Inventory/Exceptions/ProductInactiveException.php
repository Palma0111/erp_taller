<?php

namespace App\Modules\Inventory\Exceptions;

use App\Shared\Exceptions\DomainException;

/** Un producto desactivado sigue en el historial, pero no se agrega a órdenes nuevas. */
final class ProductInactiveException extends DomainException
{
    public function __construct(public readonly string $productCode)
    {
        parent::__construct(sprintf(
            'El producto %s está desactivado: no se puede agregar a una orden.',
            $productCode,
        ));
    }

    public function errorCode(): string
    {
        return 'PRODUCT_INACTIVE';
    }

    public function status(): int
    {
        return 409;
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    public function details(): array
    {
        return [['field' => 'product_id', 'message' => $this->getMessage()]];
    }
}
