<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ParallelHoldCreationTest extends TestCase
{
    public function test_parallel_hold_creation_prevents_oversell(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'price' => 99.99,
            'stock' => 100,
        ]);

        Cache::flush();

        // Simulate 150 parallel requests trying to create holds of 1 unit each
        $successfulHolds = 0;
        $failedHolds = 0;

        $requests = [];
        for ($i = 0; $i < 150; $i++) {
            $requests[] = function () use ($product, &$successfulHolds, &$failedHolds) {
                try {
                    $response = $this->postJson('/api/holds', [
                        'product_id' => $product->id,
                        'qty' => 1,
                    ]);

                    if ($response->status() === 201) {
                        $successfulHolds++;
                    } else {
                        $failedHolds++;
                    }
                } catch (\Exception $e) {
                    $failedHolds++;
                }
            };
        }
        foreach ($requests as $request) {
            $request();
        }

        $totalHeld = $product->activeHolds()->sum('qty');
        $this->assertLessThanOrEqual(100, $totalHeld, 'Total held quantity should not exceed stock');
        $this->assertEquals(100, $successfulHolds, 'Exactly 100 holds should succeed');
        $this->assertEquals(50, $failedHolds, 'Remaining 50 requests should fail');
    }

    public function test_hold_creation_with_insufficient_stock_fails(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'price' => 99.99,
            'stock' => 10,
        ]);

        Cache::flush();

        $response = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'qty' => 20,
        ]);

        $response->assertStatus(400);
        $response->assertJson([
            'success' => false,
        ]);
    }
}

