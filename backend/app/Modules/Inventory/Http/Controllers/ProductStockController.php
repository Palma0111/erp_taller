<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Http\Requests\AdjustStockRequest;
use App\Modules\Inventory\Http\Requests\ListStockMovementsRequest;
use App\Modules\Inventory\Http\Requests\RegisterStockEntryRequest;
use App\Modules\Inventory\Http\Resources\ProductResource;
use App\Modules\Inventory\Http\Resources\StockMovementResource;
use App\Modules\Inventory\Services\ProductService;
use App\Modules\Inventory\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Entradas, ajustes e historial de un producto. Las entradas y los ajustes
 * responden con el producto, para devolver la existencia nueva.
 */
class ProductStockController extends Controller
{
    public function __construct(
        private readonly StockService $stock,
        private readonly ProductService $products,
    ) {}

    public function storeEntry(RegisterStockEntryRequest $request, int $product): JsonResponse
    {
        $this->stock->registerEntry(
            $product,
            $request->quantity(),
            $request->unitCost(),
            $request->note(),
            $request->user()->id,
        );

        return ProductResource::make($this->products->get($product))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * 201 si registró un movimiento; 200 si lo contado coincidía con la existencia.
     */
    public function storeAdjustment(AdjustStockRequest $request, int $product): JsonResponse
    {
        $movement = $this->stock->adjust(
            $product,
            $request->countedStock(),
            $request->reason(),
            $request->user()->id,
        );

        return ProductResource::make($this->products->get($product))
            ->response()
            ->setStatusCode($movement === null ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function movements(ListStockMovementsRequest $request, int $product): AnonymousResourceCollection
    {
        return StockMovementResource::collection($this->products->movements($product, $request->perPage()));
    }
}
