<?php

namespace Tests\Feature;

use App\Models\Hold;
use App\Models\Product;
use App\Services\HoldService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class HoldExpiryTest extends TestCase
{
    public function test_expired_holds_restore_stock(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'price' => 99.99,
            'stock' => 100,
        ]);

        Cache::flush();

        $hold = Hold::create([
            'product_id' => $product->id,
            'qty' => 50,
            'status' => 'active',
            'expires_at' => now()->subMinute(),
        ]);

        $holdService = app(HoldService::class);
        $holdService->processExpiredHolds();

        $hold->refresh();
        $this->assertEquals('expired', $hold->status);

        $availableStock = app(\App\Services\StockCacheService::class)
            ->getAvailableStock($product->id);

        $this->assertEquals(100, $availableStock);
    }

    public function test_active_holds_do_not_expire_prematurely(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'price' => 99.99,
            'stock' => 100,
        ]);

        Cache::flush();

        $hold = Hold::create([
            'product_id' => $product->id,
            'qty' => 50,
            'status' => 'active',
            'expires_at' => now()->addMinutes(5),
        ]);

        $holdService = app(HoldService::class);
        $expiredCount = $holdService->processExpiredHolds();

        $this->assertEquals(0, $expiredCount);

        $hold->refresh();
        $this->assertEquals('active', $hold->status);
    }
}
