<?php

namespace App\Http\Controllers;

use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\StockCacheService;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    public function __construct(private StockCacheService $stockCache) {}

    public function show(int $id): JsonResponse
    {
        $product = Product::findOrFail($id);

        $availableStock = $this->stockCache->getAvailableStock($id);

        return success_response(ProductResource::item($product, ['available_stock' => $availableStock]));
    }
}

