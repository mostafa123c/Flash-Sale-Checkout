<?php

namespace App\Repositories\Interfaces;

use App\Models\Hold;
use Illuminate\Database\Eloquent\Collection;

interface HoldRepositoryInterface
{
    public function findOrFail(int $id): Hold;
    public function findOrFailWithLock(int $id): Hold;
    public function create(array $data): Hold;
    public function getExpiredHoldsWithLock(): Collection;
    public function getReservedQtyByProduct(int $productId): int;
}

