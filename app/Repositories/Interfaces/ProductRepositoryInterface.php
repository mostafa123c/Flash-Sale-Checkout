<?php

namespace App\Repositories\Interfaces;

use App\Models\Product;

interface ProductRepositoryInterface
{
    public function findOrFail(int $id): Product;
    public function findOrFailWithLock(int $id): Product;
    public function update(Product $product, array $data): bool;
    public function incrementStock(Product $product, int $qty): bool;
    public function decrementStock(Product $product, int $qty): bool;
}
