<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Exceptions\ProductCodeTakenException;
use App\Modules\Inventory\Exceptions\ProductNotFoundException;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Repositories\ProductRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Catálogo de productos. La existencia y el costo no se editan aquí: los
 * cambia StockService con entradas y ajustes. Los productos no se borran,
 * se desactivan.
 */
class ProductService
{
    /** Lo que se puede editar de un producto. */
    private const EDITABLE_FIELDS = ['code', 'name', 'description', 'unit', 'price', 'min_stock', 'is_active'];

    public function __construct(private readonly ProductRepository $products) {}

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    public function list(int $perPage, ?string $search = null, bool $lowStock = false, bool $includeInactive = false): LengthAwarePaginator
    {
        return $this->products->paginate($perPage, $search, $lowStock, $includeInactive);
    }

    /**
     * @throws ProductNotFoundException
     */
    public function get(int $id): Product
    {
        return $this->products->find($id) ?? throw new ProductNotFoundException($id);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ProductCodeTakenException
     */
    public function create(array $data): Product
    {
        $this->ensureCodeIsFree($data['code']);

        return $this->products->create($this->editable($data))->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ProductNotFoundException
     * @throws ProductCodeTakenException
     */
    public function update(int $id, array $data): Product
    {
        $product = $this->get($id);
        $this->ensureCodeIsFree($data['code'], $product->id);

        return $this->products->update($product, $this->editable($data));
    }

    /**
     * @return LengthAwarePaginator<int, StockMovement>
     *
     * @throws ProductNotFoundException
     */
    public function movements(int $id, int $perPage): LengthAwarePaginator
    {
        return $this->products->paginateMovements($this->get($id), $perPage);
    }

    /**
     * El código identifica al producto. La restricción UNIQUE de la base lo
     * garantiza también; aquí se responde con un error claro.
     *
     * @throws ProductCodeTakenException
     */
    private function ensureCodeIsFree(string $code, ?int $exceptId = null): void
    {
        if ($this->products->codeExists($code, $exceptId)) {
            throw new ProductCodeTakenException($code);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function editable(array $data): array
    {
        return array_intersect_key($data, array_flip(self::EDITABLE_FIELDS));
    }
}
