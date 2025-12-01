<?php

namespace App\Services;

use App\Repositories\Interfaces\HoldRepositoryInterface;
use App\Repositories\Interfaces\OrderRepositoryInterface;
use App\Repositories\Interfaces\PaymentWebhookLogRepositoryInterface;
use App\Repositories\Interfaces\ProductRepositoryInterface;
use App\Models\Order;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderService
{
    public function __construct(
        private StockCacheService $stockCache,
        private HoldRepositoryInterface $holdRepository,
        private OrderRepositoryInterface $orderRepository,
        private ProductRepositoryInterface $productRepository,
        private PaymentWebhookLogRepositoryInterface $webhookLogRepository,
        private LoggingService $loggingService
    ) {}

    public function createOrderFromHold(int $holdId): Order
    {
        return DB::transaction(function () use ($holdId) {
            $hold = $this->holdRepository->findOrFailWithLock($holdId);

            if (!$hold->isActive()) {
                throw new Exception('Hold is not active or has expired');
            }

            if ($hold->status === 'used') {
                throw new Exception('Hold has already been used');
            }

            $order = $this->orderRepository->create([
                'hold_id' => $hold->id,
                'product_id' => $hold->product_id,
                'qty' => $hold->qty,
                'amount' => $hold->product->price * $hold->qty,
                'status' => 'pending_payment',
            ]);

            $hold->markAsUsed();

            $this->stockCache->invalidate($hold->product_id);

            $this->loggingService->logOrderCreation($order->id, $hold->id, $hold->product_id, $order->amount);

            $this->processPendingWebhooks($order->id);

            return $order;
        });
    }

    public function processPaymentWebhook(int $orderId, string $status, string $idempotencyKey): Order
    {
        return DB::transaction(function () use ($orderId, $status, $idempotencyKey) {
            $order = $this->orderRepository->findOrFailWithLock($orderId);

            $oldStatus = $order->status;

            if ($status === 'paid') {
                $order->markAsPaid();

                $product = $this->productRepository->findOrFail($order->product_id);
                $this->productRepository->decrementStock($product, $order->qty);
                $this->stockCache->invalidate($order->product_id);

            } elseif ($status === 'failed' || $status === 'cancelled') {
                $order->markAsCancelled();
                $this->stockCache->invalidate($order->product_id);
            }

            $this->loggingService->logPaymentStatus($order->id, $oldStatus, $order->status);

            return $order;
        });
    }

    private function processPendingWebhooks(int $orderId): void
    {
        $pendingWebhooks = $this->webhookLogRepository->getPendingWebhooksByOrderId($orderId);

        foreach ($pendingWebhooks as $webhookLog) {
            $payloadOrderId = $webhookLog->payload['order_id'] ?? $orderId;

            if ($payloadOrderId == $orderId && !$webhookLog->order_id) {
                try {
                    $webhookLog->update(['order_id' => $orderId]);
                    $this->processPaymentWebhook($orderId, $webhookLog->status, $webhookLog->idempotency_key);
                } catch (Exception $e) {
                    Log::error("Failed to process pending webhook: {$e->getMessage()}");
                }
            }
        }
    }
}
