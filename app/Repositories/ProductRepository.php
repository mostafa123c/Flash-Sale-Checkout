<?php

namespace App\Repositories;

use App\Models\Product;
use App\Repositories\Interfaces\ProductRepositoryInterface;

class ProductRepository implements ProductRepositoryInterface
{
    public function findOrFail(int $id): Product
    {
        return Product::findOrFail($id);
    }

    public function findOrFailWithLock(int $id): Product
    {
        return Product::lockForUpdate()->findOrFail($id);
    }

    public function update(Product $product, array $data): bool
    {
        return $product->update($data);
    }

    public function incrementStock(Product $product, int $qty): bool
    {
        return $product->increment('stock', $qty);
    }

    public function decrementStock(Product $product, int $qty): bool
    {
        return $product->decrement('stock', $qty);
    }
}
