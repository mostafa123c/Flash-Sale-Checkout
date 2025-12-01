<?php

namespace App\Repositories\Interfaces;

use App\Models\PaymentWebhookLog;
use Illuminate\Database\Eloquent\Collection;

interface PaymentWebhookLogRepositoryInterface
{
    public function findByIdempotencyKey(string $idempotencyKey): ?PaymentWebhookLog;
    public function create(array $data): PaymentWebhookLog;
    public function getPendingWebhooksByOrderId(int $orderId): Collection;
}

