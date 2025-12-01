<?php

namespace App\Http\Resources;
class HoldResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'qty' => $this->qty,
            'status' => $this->status,
            'expires_at' => $this->expires_at->toIso8601String(),
        ];
    }
}

