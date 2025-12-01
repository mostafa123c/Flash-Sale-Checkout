<?php

namespace App\Repositories\Interfaces;

use App\Models\Log;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface LogRepositoryInterface
{
    public function create(array $data): Log;
    public function getPaginated(int $perPage = 15): LengthAwarePaginator;
    public function getStats(): array;
}
