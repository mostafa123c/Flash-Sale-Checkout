<?php

namespace App\Http\Resources;

class OrderResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'hold_id' => $this->hold_id,
            'product_id' => $this->product_id,
            'qty' => $this->qty,
            'amount' => (float) $this->amount,
            'status' => $this->status,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}

