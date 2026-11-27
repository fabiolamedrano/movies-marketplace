<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MovieResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'title'      => $this->title,
            'genre'      => $this->genre,
            'format'     => $this->format->value,
            'price'      => (float) $this->price,
            'stock'      => $this->stock,
            'synopsis'   => $this->synopsis,
            'seller_id'  => $this->user_id,
            'seller'     => $this->whenLoaded('seller', fn () => [
                'id'          => $this->seller->id,
                'name'        => $this->seller->name,
                'seller_type' => $this->seller->seller_type?->value,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
