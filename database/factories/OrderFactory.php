<?php

namespace Database\Factories;

use App\Models\Hold;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        $hold = Hold::factory()->create();
        $product = $hold->product;

        return [
            'hold_id' => $hold->id,
            'product_id' => $product->id,
            'qty' => $hold->qty,
            'amount' => $product->price * $hold->qty,
            'status' => 'pending_payment',
        ];
    }
}

