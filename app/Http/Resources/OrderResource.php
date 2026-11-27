<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * El comprador ve el pedido completo. Un vendedor solo ve su parte:
 * sus películas, su paquete y su subtotal (no lo que compraron a otros vendedores).
 */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewerId = $request->user()?->id;
        $isBuyer = $viewerId !== null && $viewerId === $this->user_id;

        $movies = $this->relationLoaded('movies') ? $this->movies : collect();
        $shipments = $this->relationLoaded('shipments') ? $this->shipments : collect();

        if (! $isBuyer) {
            $movies = $movies->where('user_id', $viewerId)->values();
            $shipments = $shipments->where('seller_id', $viewerId)->values();
        }

        $items = $movies->map(fn ($movie) => [
            'movie_id'          => $movie->id,
            'title'             => $movie->title,
            'seller_id'         => $movie->user_id,
            'quantity'          => (int) $movie->pivot->quantity,
            'price_at_purchase' => (float) $movie->pivot->price_at_purchase,
            'line_total'        => round((int) $movie->pivot->quantity * (float) $movie->pivot->price_at_purchase, 2),
        ])->values();

        return [
            'id'                => $this->id,
            'status'            => $this->status->value,
            'buyer_id'          => $this->user_id,
            // El total y los datos de pago solo los ve el comprador
            'total_amount'      => $this->when($isBuyer, fn () => (float) $this->total_amount),
            'payment_reference' => $this->when($isBuyer, fn () => $this->payment_reference),
            'paid_at'           => $this->when($isBuyer, fn () => $this->paid_at?->toIso8601String()),
            'subtotal'          => round($items->sum('line_total'), 2),
            'items'             => $items,
            'shipments'         => $shipments->map(fn ($s) => [
                'id'              => $s->id,
                'seller_id'       => $s->seller_id,
                'status'          => $s->status->value,
                'tracking_number' => $s->tracking_number,
                'shipped_at'      => $s->shipped_at?->toIso8601String(),
                'received_at'     => $s->received_at?->toIso8601String(),
            ])->values(),
            'created_at'        => $this->created_at?->toIso8601String(),
        ];
    }
}
