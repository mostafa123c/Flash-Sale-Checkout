<?php

namespace Tests\Feature;

use App\Models\Hold;
use App\Models\Order;
use App\Models\PaymentWebhookLog;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class WebhookIdempotencyTest extends TestCase
{
    public function test_duplicate_webhook_with_same_idempotency_key_processed_once(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'price' => 99.99,
            'stock' => 100,
        ]);

        $hold = Hold::create([
            'product_id' => $product->id,
            'qty' => 1,
            'status' => 'active',
            'expires_at' => now()->addMinutes(2),
        ]);

        $order = Order::create([
            'hold_id' => $hold->id,
            'product_id' => $product->id,
            'qty' => 1,
            'amount' => 99.99,
            'status' => 'pending_payment',
        ]);

        $idempotencyKey = 'test-key-' . uniqid();

        $response1 = $this->postJson('/api/payments/webhook', [
            'order_id' => $order->id,
            'status' => 'paid',
            'idempotency_key' => $idempotencyKey,
        ]);

        $response1->assertStatus(200);
        $response1->assertJson(['success' => true]);

        $order->refresh();
        $this->assertEquals('paid', $order->status);

        $response2 = $this->postJson('/api/payments/webhook', [
            'order_id' => $order->id,
            'status' => 'paid',
            'idempotency_key' => $idempotencyKey,
        ]);

        $response2->assertStatus(200);
        $response2->assertJson(['success' => true]);

        $logs = PaymentWebhookLog::where('idempotency_key', $idempotencyKey)->get();
        $this->assertCount(1, $logs);

        $order->refresh();
        $this->assertEquals('paid', $order->status);
    }

    public function test_different_idempotency_keys_create_separate_logs(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'price' => 99.99,
            'stock' => 100,
        ]);

        $hold = Hold::create([
            'product_id' => $product->id,
            'qty' => 1,
            'status' => 'active',
            'expires_at' => now()->addMinutes(2),
        ]);

        $order = Order::create([
            'hold_id' => $hold->id,
            'product_id' => $product->id,
            'qty' => 1,
            'amount' => 99.99,
            'status' => 'pending_payment',
        ]);

        $key1 = 'key-1-' . uniqid();
        $key2 = 'key-2-' . uniqid();

        $this->postJson('/api/payments/webhook', [
            'order_id' => $order->id,
            'status' => 'paid',
            'idempotency_key' => $key1,
        ]);

        $this->postJson('/api/payments/webhook', [
            'order_id' => $order->id,
            'status' => 'paid',
            'idempotency_key' => $key2,
        ]);

        $this->assertCount(2, PaymentWebhookLog::whereIn('idempotency_key', [$key1, $key2])->get());
    }
}

