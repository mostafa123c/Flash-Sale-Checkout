<?php

namespace Tests\Feature;

use App\Models\Hold;
use App\Models\Order;
use App\Models\Product;
use App\Services\StockCacheService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ProductStockTest extends TestCase
{
    public function test_product_endpoint_returns_available_stock(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'price' => 99.99,
            'stock' => 100,
        ]);

        Cache::flush();

        Hold::create([
            'product_id' => $product->id,
            'qty' => 30,
            'status' => 'active',
            'expires_at' => now()->addMinutes(2),
        ]);

        Hold::create([
            'product_id' => $product->id,
            'qty' => 20,
            'status' => 'active',
            'expires_at' => now()->addMinutes(2),
        ]);

        $response = $this->getJson("/api/products/{$product->id}");

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $data = $response->json('data');
        $this->assertEquals(100, $data['stock']);
        $this->assertEquals(50, $data['available_stock']);
    }

    public function test_stock_cache_invalidates_on_hold_creation(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'price' => 99.99,
            'stock' => 100,
        ]);

        Cache::flush();

        $stockCache = app(StockCacheService::class);

        $initialStock = $stockCache->getAvailableStock($product->id);
        $this->assertEquals(100, $initialStock);

        $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'qty' => 25,
        ]);

        $newStock = $stockCache->getAvailableStock($product->id);
        $this->assertEquals(75, $newStock);
    }

    public function test_stock_remains_reserved_after_order_creation(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'price' => 99.99,
            'stock' => 1000,
        ]);

        Cache::flush();

        $stockCache = app(StockCacheService::class);

        $holdResponse = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'qty' => 20,
        ]);

        $holdResponse->assertStatus(201);
        $holdId = $holdResponse->json('data.id');

        $stockAfterHold = $stockCache->getAvailableStock($product->id);
        $this->assertEquals(980, $stockAfterHold);

        $orderResponse = $this->postJson('/api/orders', [
            'hold_id' => $holdId,
        ]);

        $orderResponse->assertStatus(201);

        $stockAfterOrder = $stockCache->getAvailableStock($product->id);
        $this->assertEquals(980, $stockAfterOrder, 'Stock should remain reserved after order creation');

        $orderData = $orderResponse->json('data');
        $this->assertEquals('pending_payment', $orderData['status']);
    }

    public function test_stock_includes_pending_orders_in_calculation(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'price' => 99.99,
            'stock' => 100,
        ]);

        Cache::flush();

        $stockCache = app(StockCacheService::class);

        $hold = Hold::create([
            'product_id' => $product->id,
            'qty' => 30,
            'status' => 'active',
            'expires_at' => now()->addMinutes(2),
        ]);

        $order = Order::create([
            'hold_id' => $hold->id,
            'product_id' => $product->id,
            'qty' => 30,
            'amount' => 2999.70,
            'status' => 'pending_payment',
        ]);

        $hold->markAsUsed();

        $availableStock = $stockCache->getAvailableStock($product->id);
        $this->assertEquals(70, $availableStock);
    }
}

