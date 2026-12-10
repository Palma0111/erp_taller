<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Exceptions\ProductInactiveException;
use App\Modules\Inventory\Exceptions\ProductNotFoundException;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Repositories\ProductRepository;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use App\Shared\Support\Decimal;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reglas de existencia. La existencia de un producto solo cambia aquí, y
 * siempre con un movimiento en la misma transacción: así coincide en todo
 * momento con la suma de su historial y nunca queda en negativo.
 *
 * Cada operación bloquea la fila del producto. Las de órdenes se llaman desde
 * WorkOrderService dentro de su transacción, después de bloquear la orden.
 */
class StockService
{
    public function __construct(private readonly ProductRepository $products) {}

    /**
     * Llegan piezas al taller. El costo del producto pasa a ser el de esta entrada.
     *
     * @throws ProductNotFoundException
     */
    public function registerEntry(int $productId, string $quantity, string $unitCost, ?string $note, int $userId): StockMovement
    {
        $quantity = $this->positive($quantity, 'La cantidad de una entrada');
        $unitCost = Decimal::normalize($unitCost);

        return DB::transaction(function () use ($productId, $quantity, $unitCost, $note, $userId): StockMovement {
            $product = $this->lock($productId);

            return $this->move($product, StockMovementType::Entry, $quantity, $userId, [
                'unit_cost' => $unitCost,
                'reason' => $note,
            ], cost: $unitCost);
        });
    }

    /**
     * Corrige la existencia con un conteo físico y registra la diferencia. Si
     * lo contado coincide con la existencia, no registra nada y devuelve null.
     *
     * @throws ProductNotFoundException
     */
    public function adjust(int $productId, string $countedStock, string $reason, int $userId): ?StockMovement
    {
        $counted = Decimal::normalize($countedStock);
        if (Decimal::compare($counted, '0') < 0) {
            throw new InvalidArgumentException('La existencia contada no puede ser negativa.');
        }

        return DB::transaction(function () use ($productId, $counted, $reason, $userId): ?StockMovement {
            $product = $this->lock($productId);
            $difference = Decimal::subtract($counted, $product->stock);

            if (Decimal::compare($difference, '0') === 0) {
                return null;
            }

            return $this->move($product, StockMovementType::Adjustment, $difference, $userId, ['reason' => $reason]);
        });
    }

    /**
     * Bloquea el producto de una línea que se va a agregar y comprueba que se
     * pueda usar. Se llama antes de crear la línea, para que un producto
     * inexistente o desactivado se rechace con su propio error.
     *
     * @throws ProductNotFoundException
     * @throws ProductInactiveException
     */
    public function lockForNewItem(int $productId): Product
    {
        $product = $this->lock($productId);

        if (! $product->is_active) {
            throw new ProductInactiveException($product->code);
        }

        return $product;
    }

    /**
     * Saca del inventario la cantidad de una línea recién agregada.
     *
     * @throws ProductNotFoundException
     * @throws ProductInactiveException
     * @throws InsufficientStockException
     */
    public function takeForItem(WorkOrderItem $item, int $userId): StockMovement
    {
        $product = $this->lockForNewItem($this->productIdOf($item));

        $quantity = $this->positive($item->quantity, 'La cantidad de una línea');

        return $this->move($product, StockMovementType::WorkOrderOut, Decimal::subtract('0', $quantity), $userId, $this->itemLink($item));
    }

    /**
     * La línea ya tiene su cantidad nueva: saca o devuelve solo la diferencia
     * con la anterior. Si no cambió, no registra nada y devuelve null.
     *
     * @throws ProductNotFoundException
     * @throws InsufficientStockException
     */
    public function changeItemQuantity(WorkOrderItem $item, string $previousQuantity, int $userId): ?StockMovement
    {
        // Lo que vuelve al inventario: positivo si la línea bajó, negativo si subió.
        $difference = Decimal::subtract(Decimal::normalize($previousQuantity), Decimal::normalize($item->quantity));

        if (Decimal::compare($difference, '0') === 0) {
            return null;
        }

        $type = Decimal::compare($difference, '0') > 0 ? StockMovementType::WorkOrderReturn : StockMovementType::WorkOrderOut;

        return $this->move($this->lock($this->productIdOf($item)), $type, $difference, $userId, $this->itemLink($item));
    }

    /**
     * Devuelve todo lo que tenía la línea: se quitó o se canceló su orden. Se
     * llama antes de borrar la línea, para que el movimiento la enlace.
     *
     * @throws ProductNotFoundException
     */
    public function returnItem(WorkOrderItem $item, int $userId): StockMovement
    {
        $product = $this->lock($this->productIdOf($item));

        return $this->move($product, StockMovementType::WorkOrderReturn, Decimal::normalize($item->quantity), $userId, $this->itemLink($item));
    }

    /**
     * Bloquea de una vez los productos que se van a mover, en orden de id.
     * Se usa al cancelar una orden con varias líneas del inventario.
     *
     * @param  list<int>  $productIds
     */
    public function lockProducts(array $productIds): void
    {
        $this->products->lockMany(array_values(array_unique($productIds)));
    }

    /**
     * Registra el movimiento y guarda la existencia que deja. Nunca la deja
     * en negativo.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws InsufficientStockException
     */
    private function move(
        Product $product,
        StockMovementType $type,
        string $quantity,
        int $userId,
        array $attributes = [],
        ?string $cost = null,
    ): StockMovement {
        $stockAfter = Decimal::add($product->stock, $quantity);

        if (Decimal::compare($stockAfter, '0') < 0) {
            throw new InsufficientStockException(
                $product->code,
                $product->stock,
                Decimal::subtract($product->stock, $stockAfter),
            );
        }

        $movement = $this->products->createMovement($product, [
            ...$attributes,
            'type' => $type,
            'quantity' => $quantity,
            'stock_after' => $stockAfter,
            'created_by' => $userId,
        ]);

        $this->products->saveStock($product, $stockAfter, $cost);

        return $movement;
    }

    /**
     * @throws ProductNotFoundException
     */
    private function lock(int $productId): Product
    {
        return $this->products->findForUpdate($productId) ?? throw new ProductNotFoundException($productId);
    }

    private function productIdOf(WorkOrderItem $item): int
    {
        return $item->product_id ?? throw new InvalidArgumentException('La línea no tiene producto del inventario.');
    }

    /**
     * @return array{work_order_id: int, work_order_item_id: int}
     */
    private function itemLink(WorkOrderItem $item): array
    {
        return ['work_order_id' => $item->work_order_id, 'work_order_item_id' => $item->id];
    }

    /** Las reglas solo reciben cantidades positivas; la validación de la API las filtra antes. */
    private function positive(string $value, string $what): string
    {
        $value = Decimal::normalize($value);

        if (Decimal::compare($value, '0') <= 0) {
            throw new InvalidArgumentException("{$what} debe ser mayor que cero.");
        }

        return $value;
    }
}
