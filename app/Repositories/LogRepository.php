<?php

namespace App\Repositories;

use App\Models\Log;
use App\Repositories\Interfaces\LogRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class LogRepository implements LogRepositoryInterface
{
    public function create(array $data): Log
    {
        return Log::create($data);
    }

    public function getPaginated(int $perPage = 15): LengthAwarePaginator
    {
        $query = Log::filter()->latest();

        return $query->paginate($perPage);
    }

    public function getStats(): array
    {
        $query = Log::filter();

        return [
            'total_logs' => $query->count(),
            'by_type' => $query->selectRaw('type, count(*) as count')
                ->groupBy('type')
                ->pluck('count', 'type')
                ->toArray(),
            'by_level' => $query->selectRaw('level, count(*) as count')
                ->groupBy('level')
                ->pluck('count', 'level')
                ->toArray(),
            'recent_errors' => Log::ofLevel('error')
                ->recent(7)
                ->count(),
            'recent_warnings' => Log::ofLevel('warning')
                ->recent(7)
                ->count(),
        ];
    }
}
