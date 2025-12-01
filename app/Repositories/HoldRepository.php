<?php

namespace App\Repositories;

use App\Models\Hold;
use App\Repositories\Interfaces\HoldRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class HoldRepository implements HoldRepositoryInterface
{
    public function findOrFail(int $id): Hold
    {
        return Hold::findOrFail($id);
    }

    public function findOrFailWithLock(int $id): Hold
    {
        return Hold::lockForUpdate()->findOrFail($id);
    }

    public function create(array $data): Hold
    {
        return Hold::create($data);
    }

    public function getExpiredHoldsWithLock(): Collection
    {
        return Hold::expired()->lockForUpdate()->get();
    }

    public function getReservedQtyByProduct(int $productId): int
    {
        return Hold::where('product_id', $productId)
            ->where('status', 'active')
            ->where('expires_at', '>', now())
            ->sum('qty');
    }
}

