<?php

namespace App\Repositories\Interfaces;

use App\Models\Order;
use Illuminate\Database\Eloquent\Collection;

interface OrderRepositoryInterface
{
    public function find(int $id): ?Order;
    public function findOrFailWithLock(int $id): Order;
    public function create(array $data): Order;
}

