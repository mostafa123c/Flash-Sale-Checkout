<?php

namespace App\Http\Resources;

class ProductResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'price' => (float) $this->price,
            'stock' => $this->stock,
            'available_stock' => $this->available_stock ?? null,
        ];
    }
}

