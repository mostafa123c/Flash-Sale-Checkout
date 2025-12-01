<?php

namespace App\Repositories;

use App\Models\Order;
use App\Repositories\Interfaces\OrderRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class OrderRepository implements OrderRepositoryInterface
{
    public function find(int $id): ?Order
    {
        return Order::find($id);
    }

    public function findOrFailWithLock(int $id): Order
    {
        return Order::lockForUpdate()->findOrFail($id);
    }

    public function create(array $data): Order
    {
        return Order::create($data);
    }
}

