<?php

namespace App\Http\Controllers;

use App\Http\Requests\PaymentWebhookRequest;
use App\Http\Resources\OrderResource;
use App\Repositories\Interfaces\OrderRepositoryInterface;
use App\Repositories\Interfaces\PaymentWebhookLogRepositoryInterface;
use App\Services\LoggingService;
use App\Services\OrderService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class PaymentWebhookController extends Controller
{
    public function __construct(
        private OrderService $orderService,
        private OrderRepositoryInterface $orderRepository,
        private PaymentWebhookLogRepositoryInterface $webhookLogRepository,
        private LoggingService $loggingService
    ) {}

    public function webhook(PaymentWebhookRequest $request): JsonResponse
    {
        return DB::transaction(function () use ($request) {
            $existingLog = $this->webhookLogRepository->findByIdempotencyKey($request->idempotency_key);

            if ($existingLog) {
                $orderData = null;
                if ($existingLog->order_id) {
                    $order = $this->orderRepository->find($existingLog->order_id);
                    if ($order) {
                        $orderData = OrderResource::item($order);
                    }
                }

                $this->loggingService->logWebhook($request->idempotency_key, $request->order_id, $request->status, true, true);

                return success_response($orderData, 'Webhook already processed');
            }

            $order = $this->orderRepository->find($request->order_id);

            $this->webhookLogRepository->create([
                'idempotency_key' => $request->idempotency_key,
                'order_id' => $order ? $order->id : null,
                'payload' => $request->all(),
                'status' => $request->status,
            ]);

            if (!$order) {
                $this->loggingService->logWebhook($request->idempotency_key, $request->order_id, $request->status, false, true, null, 'webhook_logged_for_later_processing');
                return success_response(null, 'Webhook logged, order will be processed when created');
            }

            try {
                $order = $this->orderService->processPaymentWebhook( $request->order_id,$request->status,$request->idempotency_key);

                $this->loggingService->logWebhook($request->idempotency_key, $request->order_id, $request->status, false, true);

                return success_response(OrderResource::item($order));
            } catch (Exception $e) {
                $this->loggingService->logWebhook($request->idempotency_key, $request->order_id, $request->status, false, false, $e->getMessage());

                return error_response($e->getMessage(), 200);
            }
        });
    }
}
