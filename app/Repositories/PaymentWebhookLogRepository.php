<?php

namespace App\Repositories;

use App\Models\PaymentWebhookLog;
use App\Repositories\Interfaces\PaymentWebhookLogRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class PaymentWebhookLogRepository implements PaymentWebhookLogRepositoryInterface
{
    public function findByIdempotencyKey(string $idempotencyKey): ?PaymentWebhookLog
    {
        return PaymentWebhookLog::where('idempotency_key', $idempotencyKey)->first();
    }

    public function create(array $data): PaymentWebhookLog
    {
        return PaymentWebhookLog::create($data);
    }

    public function getPendingWebhooksByOrderId(int $orderId): Collection
    {
        return PaymentWebhookLog::where(function ($query) use ($orderId) {
            $query->where('order_id', $orderId)
                ->orWhere(function ($q) use ($orderId) {
                    $q->whereNull('order_id')->whereJsonContains('payload->order_id', $orderId);
                });
        })->get();
    }
}

