<?php

namespace Tests\Feature;

use App\Models\Hold;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class OrderCreationTest extends TestCase
{
    public function test_order_creation_with_expired_hold_fails(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'price' => 99.99,
            'stock' => 100,
        ]);

        Cache::flush();

        $hold = Hold::create([
            'product_id' => $product->id,
            'qty' => 1,
            'status' => 'active',
            'expires_at' => now()->subMinute(),
        ]);

        $response = $this->postJson('/api/orders', [
            'hold_id' => $hold->id,
        ]);

        $response->assertStatus(400);
        $response->assertJson([
            'success' => false,
        ]);
    }

    public function test_order_creation_with_used_hold_fails(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'price' => 99.99,
            'stock' => 100,
        ]);

        Cache::flush();

        $hold = Hold::create([
            'product_id' => $product->id,
            'qty' => 1,
            'status' => 'used',
            'expires_at' => now()->addMinutes(2),
        ]);

        $response = $this->postJson('/api/orders', [
            'hold_id' => $hold->id,
        ]);

        $response->assertStatus(400);
        $response->assertJson([
            'success' => false,
        ]);
    }

    public function test_order_creation_with_valid_hold_succeeds(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'price' => 99.99,
            'stock' => 100,
        ]);

        Cache::flush();

        $hold = Hold::create([
            'product_id' => $product->id,
            'qty' => 2,
            'status' => 'active',
            'expires_at' => now()->addMinutes(2),
        ]);

        $response = $this->postJson('/api/orders', [
            'hold_id' => $hold->id,
        ]);

        $response->assertStatus(201);
        $response->assertJson([
            'success' => true,
        ]);

        $data = $response->json('data');
        $this->assertEquals($hold->id, $data['hold_id']);
        $this->assertEquals($product->id, $data['product_id']);
        $this->assertEquals(2, $data['qty']);
        $this->assertEquals(199.98, $data['amount']); // 99.99 * 2
        $this->assertEquals('pending_payment', $data['status']);

        $hold->refresh();
        $this->assertEquals('used', $hold->status);
    }
}

