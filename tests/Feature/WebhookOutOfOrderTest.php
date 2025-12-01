<?php

namespace Tests\Feature;

use App\Models\Hold;
use App\Models\Order;
use App\Models\PaymentWebhookLog;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WebhookOutOfOrderTest extends TestCase
{
    public function test_webhook_arrives_before_order_exists(): void
    {
        $orderId = 999; // Non-existent order ID
        $idempotencyKey = 'out-of-order-' . uniqid();

        // Webhook arrives first
        $response = $this->postJson('/api/payments/webhook', [
            'order_id' => $orderId,
            'status' => 'paid',
            'idempotency_key' => $idempotencyKey,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        $log = PaymentWebhookLog::where('idempotency_key', $idempotencyKey)->first();
        $this->assertNotNull($log);
        $this->assertNull($log->order_id); // FK is null
        $this->assertEquals($orderId, $log->payload['order_id']); // Stored in payload
        $this->assertEquals('paid', $log->status);
    }

    public function test_webhook_arrives_during_order_creation(): void
    {
        $product = Product::factory()->create(['stock' => 100]);
        $hold = Hold::factory()->create([
            'product_id' => $product->id,
            'qty' => 1,
            'status' => 'active',
            'expires_at' => now()->addMinutes(2),
        ]);

        $idempotencyKey = 'race-condition-' . uniqid();

        DB::transaction(function () use ($hold, $idempotencyKey) {
            $order = Order::create([
                'hold_id' => $hold->id,
                'product_id' => $hold->product_id,
                'qty' => $hold->qty,
                'amount' => $hold->product->price * $hold->qty,
                'status' => 'pending_payment',
            ]);

            $webhookResponse = $this->postJson('/api/payments/webhook', [
                'order_id' => $order->id,
                'status' => 'paid',
                'idempotency_key' => $idempotencyKey,
            ]);

            $webhookResponse->assertStatus(200);
            $webhookResponse->assertJson(['success' => true]);

            $order->refresh();
            $this->assertEquals('paid', $order->status);
        });
    }

    public function test_pending_webhook_processed_when_order_created(): void
    {
        $product = Product::factory()->create(['stock' => 100]);
        $hold = Hold::factory()->create([
            'product_id' => $product->id,
            'qty' => 1,
            'status' => 'active',
            'expires_at' => now()->addMinutes(2),
        ]);

        $idempotencyKey = 'pending-webhook-' . uniqid();

        $futureOrderId = 9999;
        $this->postJson('/api/payments/webhook', [
            'order_id' => $futureOrderId,
            'status' => 'paid',
            'idempotency_key' => $idempotencyKey,
        ]);

        $log = PaymentWebhookLog::where('idempotency_key', $idempotencyKey)->first();
        $this->assertNotNull($log);
        $this->assertNull($log->order_id);

        $order = new Order([
            'hold_id' => $hold->id,
            'product_id' => $hold->product_id,
            'qty' => $hold->qty,
            'amount' => $hold->product->price * $hold->qty,
            'status' => 'pending_payment',
        ]);
        $order->id = $futureOrderId;
        $order->save();

        $pendingWebhooks = PaymentWebhookLog::where(function ($query) use ($futureOrderId) {
            $query->where('order_id', $futureOrderId)
                ->orWhere(function ($q) use ($futureOrderId) {
                    $q->whereNull('order_id')->whereJsonContains('payload->order_id', $futureOrderId);
                });
        })->get();

        $this->assertCount(1, $pendingWebhooks);
        $this->assertEquals($futureOrderId, $pendingWebhooks->first()->payload['order_id']);
    }
}
