<?php

namespace App\Http\Controllers;

use App\Http\Resources\LogResource;
use App\Repositories\Interfaces\LogRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogController extends Controller
{
    public function __construct(private LogRepositoryInterface $logRepository) {}


    public function index(Request $request): JsonResponse
    {
        $perPage = $request->get('limit', 15);
        $logs = $this->logRepository->getPaginated($perPage);

        return success_response(LogResource::pagination($logs));
    }

    public function stats(): JsonResponse
    {
        $stats = $this->logRepository->getStats();

        return success_response($stats);
    }
}
