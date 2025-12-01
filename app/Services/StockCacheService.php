<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\Cache;

class StockCacheService
{
    private const CACHE_PREFIX = 'product_stock:';
    private const CACHE_TTL = 600; // 10 minutes

    public function getAvailableStock(int $productId): int
    {
        return Cache::remember($this->getCacheKey($productId),self::CACHE_TTL,
            fn() => $this->calculateAvailableStock($productId)
        );
    }

    public function invalidate(int $productId): void
    {
        Cache::forget($this->getCacheKey($productId));
    }

    public function updateStock(int $productId, int $newStock): void
    {
        Product::where('id', $productId)->update(['stock' => $newStock]);
        $this->invalidate($productId);
    }

    public function calculateAvailableStock(int $productId): int
    {
        $product = Product::findOrFail($productId);

        $reservedByHolds = $product->activeHolds()->where('expires_at', '>', now())->sum('qty');

        $reservedByOrders = $product->orders()->where('status', 'pending_payment')->sum('qty');

        $totalReserved = $reservedByHolds + $reservedByOrders;

        return max(0, $product->stock - $totalReserved);
    }

    private function getCacheKey(int $productId): string
    {
        return self::CACHE_PREFIX . $productId;
    }
}
