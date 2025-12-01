<?php

namespace App\Services;

use App\Repositories\Interfaces\LogRepositoryInterface;

class LoggingService
{
    public function __construct(private LogRepositoryInterface $logRepository) {}

    public function log(string $type, string $level, string $message, array $context = []): void
    {
        $this->logRepository->create(['type' => $type, 'level' => $level, 'message' => $message, 'context' => $context]);
    }

    public function logHoldCreation(int $productId, int $qty, bool $success, ?int $holdId = null, ?string $reason = null): void
    {
        $context = [
            'product_id' => $productId,
            'qty' => $qty,
            'success' => $success,
        ];

        if ($holdId) {
            $context['hold_id'] = $holdId;
        }

        if ($reason) {
            $context['reason'] = $reason;
        }

        $this->log(
            'hold_creation',
            $success ? 'info' : 'warning',
            $success ? 'Hold created successfully' : 'Hold creation failed',
            $context
        );
    }

    public function logHoldExpiry(int $holdId, int $productId, int $qty): void
    {
        $this->log('hold_expiry', 'info', 'Hold expired', [
            'hold_id' => $holdId,
            'product_id' => $productId,
            'qty' => $qty,
        ]);
    }

    public function logOrderCreation(int $orderId, int $holdId, int $productId, mixed $amount): void
    {
        $this->log('order_creation', 'info', 'Order created', [
            'order_id' => $orderId,
            'hold_id' => $holdId,
            'product_id' => $productId,
            'amount' => $amount,
        ]);
    }

    public function logPaymentStatus(int $orderId, string $oldStatus, string $newStatus): void
    {
        $this->log('payment_status', 'info', 'Payment status changed', [
            'order_id' => $orderId,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
        ]);
    }

    public function logWebhook(string $idempotencyKey, int $orderId, string $status, bool $isDuplicate, bool $success, ?string $error = null, ?string $action = null): void
    {
        $context = [
            'idempotency_key' => $idempotencyKey,
            'order_id' => $orderId,
            'status' => $status,
            'is_duplicate' => $isDuplicate,
            'success' => $success,
        ];

        if ($error) {
            $context['error'] = $error;
        }

        if ($action) {
            $context['action'] = $action;
        }

        $message = match (true) {
            $isDuplicate => 'Webhook duplicate detected (idempotent)',
            $action === 'webhook_logged_for_later_processing' => 'Out-of-order webhook received',
            $success => 'Webhook processed successfully',
            default => 'Webhook processing failed',
        };

        $this->log('webhook', $success ? 'info' : 'error', $message, $context);
    }
}
