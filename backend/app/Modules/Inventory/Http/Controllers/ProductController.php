<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Http\Requests\ListProductsRequest;
use App\Modules\Inventory\Http\Requests\StoreProductRequest;
use App\Modules\Inventory\Http\Requests\UpdateProductRequest;
use App\Modules\Inventory\Http\Resources\ProductResource;
use App\Modules\Inventory\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Catálogo de productos. No hay DELETE: un producto se desactiva con PUT.
 */
class ProductController extends Controller
{
    public function __construct(private readonly ProductService $products) {}

    public function index(ListProductsRequest $request): AnonymousResourceCollection
    {
        return ProductResource::collection($this->products->list(
            $request->perPage(),
            $request->search(),
            $request->lowStock(),
            $request->includeInactive(),
        ));
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        return ProductResource::make($this->products->create($request->validated()))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(int $product): ProductResource
    {
        return ProductResource::make($this->products->get($product));
    }

    public function update(UpdateProductRequest $request, int $product): ProductResource
    {
        return ProductResource::make($this->products->update($product, $request->validated()));
    }
}
