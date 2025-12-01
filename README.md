# Flash-Sale Checkout System

A high-concurrency Laravel 12 API designed for flash sales with accurate stock management, temporary holds, and idempotent payment webhooks. Built to handle burst traffic without overselling.

---

## Table of Contents

1. [Assumptions &amp; Invariants](#assumptions--invariants)
2. [Architecture Overview](#architecture-overview)
3. [Concurrency &amp; Correctness Strategy](#concurrency--correctness-strategy)
4. [Idempotency Strategy](#idempotency-strategy)
5. [Installation &amp; Setup](#installation--setup)
6. [How to Run Tests](#how-to-run-tests)
7. [API Documentation](#api-documentation)
8. [Data Model](#data-model)
9. [Caching Strategy](#caching-strategy)
10. [Background Processing](#background-processing)
11. [Logging &amp; Metrics](#logging--metrics)

---

## Assumptions & Invariants

### Assumptions

1. **Single Product Flash Sale**: System handles one product at a time (extensible to multiple)
2. **2-Minute Hold Duration**: Temporary reservations expire after 2 minutes (configurable)
3. **Payment Webhook Behavior**: Webhooks may arrive out-of-order or multiple times but will eventually arrive
4. **Database Consistency**: MySQL InnoDB with row-level locking ensures ACID transactions
5. **Cache Invalidation**: Cache invalidated on every stock mutation to prevent stale reads

### Invariants Enforced

1. **No Overselling**: `available_stock = product.stock - (active_holds + pending_payment_orders)`
2. **Hold Uniqueness**: Each hold can only be used once to create an order
3. **Order State Machine**: Orders transition: `pending_payment` → `paid` OR `cancelled` (no other paths)
4. **Webhook Idempotency**: Same `idempotency_key` processed exactly once, regardless of retries
5. **Stock Conservation**: Stock restored only when:
    - Hold expires (status → `expired`)
    - Payment fails/cancels (order → `cancelled`)
    - Never restored on successful payment (permanently sold)
6. **Out-of-Order Safety**: Webhooks arriving before order creation are logged and processed when order exists

---

## Architecture Overview

The system implements a **hold-based reservation pattern** to prevent overselling:

1. **Products** maintain finite stock with cached availability calculations
2. **Holds** create temporary 2-minute reservations that immediately reduce available stock
3. **Orders** consume holds and transition through payment states
4. **Payment Webhooks** handle idempotent payment processing with out-of-order event support

### Key Components

| Component              | Responsibility                                                                |
| ---------------------- | ----------------------------------------------------------------------------- |
| **StockCacheService**  | Manages Redis/database cache for fast stock reads with automatic invalidation |
| **HoldService**        | Creates and expires holds with row-level locking for transactional safety     |
| **OrderService**       | Processes order creation and payment webhooks                                 |
| **LoggingService**     | Generic logging service storing logs in database and file                     |
| **ExpireHoldsCommand** | Scheduled command (every minute) to expire holds and restore stock            |

---

## Concurrency & Correctness Strategy

### Row-Level Locking

All critical operations use MySQL `SELECT ... FOR UPDATE` to prevent race conditions:

-   **Hold Creation**: Locks product row → calculates available stock → creates hold atomically
-   **Order Creation**: Locks hold row → validates status → creates order atomically
-   **Hold Expiry**: Locks hold rows during batch expiration to prevent double-processing

### Cache Strategy

-   **Read Path**: Stock availability cached for 10 minutes (configurable TTL)
-   **Write Path**: Cache invalidated on every stock mutation (hold creation, expiry, order cancellation)
-   **Calculation**: `available_stock = total_stock - (active_holds + pending_payment_orders)`

**Benefits:**

-   Fast reads during high traffic
-   Never stale stock data (cache always invalidated on mutations)
-   Accurate availability calculations

### Deadlock Handling

-   Database transactions with retry logic on deadlock detection
-   Row-level locking order enforced (always lock product before hold)
-   Structured logging for contention metrics

---

## Idempotency Strategy

### Payment Webhook Idempotency

The system uses a **database-backed idempotency key** approach:

1. Every webhook request includes an `idempotency_key`
2. Keys stored in `payment_webhook_logs` table with **unique constraint**
3. Duplicate keys return `200 OK` without reprocessing
4. Out-of-order webhooks are logged and processed when order exists

**Benefits:**

-   Safe retries: Payment providers can retry webhooks without side effects
-   Out-of-order handling: Webhooks arriving before order creation are logged and processed later

---

## Installation & Setup

### Prerequisites

-   PHP 8.2+
-   Composer
-   MySQL 8.0+ (or SQLite for development)
-   Redis (optional, for cache - falls back to database cache)

### Steps

1. **Clone & Install**

    ```bash
    git clone <repository-url>
    cd Flash-Sale-Checkout
    composer install
    ```

2. **Environment**

    ```bash
    cp .env.example .env
    php artisan key:generate
    ```

3. **Configure Database** in `.env`:

    ```env
    DB_CONNECTION=mysql
    DB_HOST=127.0.0.1
    DB_PORT=3306
    DB_DATABASE=flash_sale
    DB_USERNAME=root
    DB_PASSWORD=
    ```

4. **Run Migrations & Seed**

    ```bash
    php artisan migrate
    php artisan db:seed
    ```

5. **Start Development Server**

    ```bash
    php artisan serve
    ```

6. **Start Scheduler** (for hold expiry command):

    ```bash
    php artisan schedule:work
    ```

---

## How to Run Tests

Run the full test suite:

```bash
php artisan test
```

### Test Coverage

The test suite demonstrates all core requirements:

| Test                         | Validates                                                  |
| ---------------------------- | ---------------------------------------------------------- |
| **ParallelHoldCreationTest** | No overselling under concurrent requests at stock boundary |
| **HoldExpiryTest**           | Expired holds restore availability (auto-release)          |
| **WebhookIdempotencyTest**   | Duplicate webhook keys processed exactly once              |
| **WebhookOutOfOrderTest**    | Webhooks arriving before order creation handled correctly  |
| **OrderCreationTest**        | Order creation with expired/used holds fails appropriately |
| **ProductStockTest**         | Stock calculation and cache invalidation work correctly    |

---

## API Documentation

### Products

| Method | URL                | Description                                                    | Fields |
| ------ | ------------------ | -------------------------------------------------------------- | ------ |
| GET    | /api/products/{id} | Returns product with accurate available stock (fast & correct) | -      |

**Response:**

```json
{
    "id": 1,
    "name": "Flash Sale Product",
    "price": 99.99,
    "stock": 100,
    "available_stock": 75
}
```

### Holds

| Method | URL        | Description                                      | Fields          |
| ------ | ---------- | ------------------------------------------------ | --------------- |
| POST   | /api/holds | Create 2-minute hold (immediately reduces stock) | product_id, qty |

**Request:**

```json
{
    "product_id": 1,
    "qty": 5
}
```

**Response:**

```json
{
    "hold_id": "abc123",
    "expires_at": "2025-12-01T23:04:36Z"
}
```

### Orders

| Method | URL         | Description                             | Fields  |
| ------ | ----------- | --------------------------------------- | ------- |
| POST   | /api/orders | Create order from valid, unexpired hold | hold_id |

**Request:**

```json
{
    "hold_id": "abc123"
}
```

**Response:**

```json
{
    "order_id": 456,
    "status": "pending_payment",
    "amount": 499.95
}
```

### Payment Webhook

| Method | URL                   | Description                           | Fields                            |
| ------ | --------------------- | ------------------------------------- | --------------------------------- |
| POST   | /api/payments/webhook | Idempotent webhook (safe for retries) | order_id, status, idempotency_key |

**Request:**

```json
{
    "order_id": 456,
    "status": "paid",
    "idempotency_key": "unique-key-123"
}
```

**Status values:** `paid`, `failed`, `cancelled`

### Application Logs

| Method | URL             | Description                   | Query Parameters                                  |
| ------ | --------------- | ----------------------------- | ------------------------------------------------- |
| GET    | /api/logs       | Paginated logs with filtering | type, level, days, context\_{key}, per_page, page |
| GET    | /api/logs/stats | Log statistics                | days                                              |

**Example:**

```bash
# Filter by type and level
curl http://localhost:8000/api/logs?type=webhook&level=error

# Filter by context (any key)
curl http://localhost:8000/api/logs?context_product_id=1&context_order_id=456
```

---

## Data Model

### Products

-   `id`, `name`, `price`, `stock`

### Holds

-   `id`, `product_id`, `qty`, `status` (active/used/expired), `expires_at`

### Orders

-   `id`, `hold_id`, `product_id`, `qty`, `amount`, `status` (pending_payment/paid/cancelled)

### Payment Webhook Logs

-   `id`, `idempotency_key` (unique), `order_id`, `payload` (JSON), `status`

---

## Caching Strategy

### Stock Availability Cache

-   **Key Pattern**: `product_stock:{product_id}`
-   **TTL**: 600 seconds (10 minutes)
-   **Invalidation**: On every hold creation, expiry, or order cancellation
-   **Calculation**: Real-time calculation of `stock - (active_holds + pending_payment_orders)`

### Cache Backend

-   **Primary**: Redis (if configured)
-   **Fallback**: Database cache (if Redis unavailable)

**Why This Works:**

-   Fast reads prevent expensive calculations on every product request
-   Cache invalidation ensures mutations immediately reflect in next read
-   No stale data: every stock mutation invalidates cache, forcing recalculation

---

## Background Processing

### Hold Expiry Command

Runs every minute via Laravel scheduler (configured in `routes/console.php`):

-   Scans for expired holds (`status = 'active'` AND `expires_at <= now()`)
-   Uses row-level locking to prevent race conditions
-   Marks holds as expired and invalidates stock cache
-   Restores stock availability globally

**Manual execution:**

```bash
php artisan holds:expire
```

**Guarantees:**

-   Won't double-run (database locking)
-   Won't miss items (scheduled every minute)
-   Automatically releases availability (not only on read)

---

## Logging & Metrics

### Where to See Logs

**1. API Endpoint:**

```bash
# View all logs
curl http://localhost:8000/api/logs

# Filter by type
curl http://localhost:8000/api/logs?type=webhook

# View statistics
curl http://localhost:8000/api/logs/stats
```

### Log Categories

| Category               | Examples                                                                 |
| ---------------------- | ------------------------------------------------------------------------ |
| **Hold Operations**    | Hold created, Hold expired, Stock contention detected                    |
| **Order Operations**   | Order created, Payment status changed                                    |
| **Webhook Operations** | Webhook processed, Duplicate detected (idempotent), Out-of-order webhook |

### Metrics to Monitor

1. **Contention Metrics**: Count of "Stock contention detected" logs
2. **Webhook Deduplication**: Count of "Webhook duplicate detected" logs
3. **Out-of-Order Webhooks**: Count of "Out-of-order webhook received" logs
4. **Hold Expiry Rate**: Count of "Hold expired" logs per minute
5. **Payment Success Rate**: Ratio of "paid" vs "cancelled" status changes
