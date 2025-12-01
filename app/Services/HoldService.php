<?php

namespace App\Services;

use App\Repositories\Interfaces\HoldRepositoryInterface;
use App\Repositories\Interfaces\ProductRepositoryInterface;
use App\Models\Hold;
use Exception;
use Illuminate\Support\Facades\DB;

class HoldService
{
    public function __construct(
        private StockCacheService $stockCache,
        private HoldRepositoryInterface $holdRepository,
        private ProductRepositoryInterface $productRepository,
        private LoggingService $loggingService
    ) {}

    public function createHold(int $productId, int $qty): Hold
    {
        return DB::transaction(function () use ($productId, $qty) {
            $product = $this->productRepository->findOrFailWithLock($productId);

            $reservedByHolds = $this->holdRepository->getReservedQtyByProduct($productId);
            $reservedByOrders = $product->orders()->where('status', 'pending_payment')->sum('qty');
            $totalReserved = $reservedByHolds + $reservedByOrders;
            $availableStock = max(0, $product->stock - $totalReserved);

            if ($availableStock < $qty) {
                $this->loggingService->logHoldCreation($productId, $qty, false, null, "Insufficient stock. Available: {$availableStock}, Requested: {$qty}");
                throw new Exception("Insufficient stock. Available: {$availableStock}, Requested: {$qty}");
            }

            $hold = $this->holdRepository->create(['product_id' => $productId, 'qty' => $qty, 'status' => 'active', 'expires_at' => now()->addMinutes(2),]);

            $this->stockCache->invalidate($productId);

            $this->loggingService->logHoldCreation($productId, $qty, true, $hold->id);

            return $hold;
        });
    }

    public function processExpiredHolds(): int
    {
        return DB::transaction(function () {
            $expiredHolds = $this->holdRepository->getExpiredHoldsWithLock();

            if ($expiredHolds->isEmpty()) {
                return 0;
            }

            $productIds = [];
            $count = 0;

            foreach ($expiredHolds as $hold) {
                if ($hold->status === 'active' && $hold->expires_at->isPast()) {
                    $hold->markAsExpired();
                    $productIds[] = $hold->product_id;
                    $this->loggingService->logHoldExpiry($hold->id, $hold->product_id, $hold->qty);
                    $count++;
                }
            }

            foreach (array_unique($productIds) as $productId) {
                $this->stockCache->invalidate($productId);
            }

            return $count;
        });
    }
}
