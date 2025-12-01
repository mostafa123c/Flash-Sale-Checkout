<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateHoldRequest;
use App\Http\Resources\HoldResource;
use App\Services\HoldService;
use Illuminate\Http\JsonResponse;

class HoldController extends Controller
{
    public function __construct(private HoldService $holdService) {}

    public function store(CreateHoldRequest $request): JsonResponse
    {
        $hold = $this->holdService->createHold($request->product_id, $request->qty);

        return success_response( HoldResource::item($hold), null, 201);
    }
}

