<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Movie;
use App\Models\Order;
use App\Models\OrderShipment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(private readonly PaymentService $payments) {}

    public function listForUser(int $userId, ?int $perPage = null): LengthAwarePaginator
    {
        return Order::with(['movies', 'shipments'])
            ->where('user_id', $userId)
            ->latest()
            ->paginate($perPage ?? config('marketplace.per_page'));
    }

    /** Pedidos que incluyen un paquete de este vendedor */
    public function listForSeller(int $sellerId, ?int $perPage = null): LengthAwarePaginator
    {
        return Order::with(['movies', 'shipments'])
            ->whereHas('shipments', fn ($q) => $q->where('seller_id', $sellerId))
            ->latest()
            ->paginate($perPage ?? config('marketplace.per_page'));
    }

    public function find(int $orderId): Order
    {
        return Order::with(['movies', 'shipments'])->findOrFail($orderId);
    }

    /**
     * Crea un pedido de forma atómica: stock, pago, pedido y paquetes, o nada.
     *
     * @param  array<int, array{movie_id:int, quantity:int}>  $items
     * @param  array{card_number:string, expiry:string, cvv:string}  $payment
     */
    public function create(int $userId, array $items, array $payment): Order
    {
        // Si llega la misma película dos veces, se suman las cantidades.
        // sortKeys: siempre se piden los bloqueos en el mismo orden (por id)
        $requested = collect($items)
            ->groupBy('movie_id')
            ->map(fn ($group) => (int) $group->sum('quantity'))
            ->sortKeys();

        // Transacción: si algo falla (sin stock, pago rechazado) se revierte todo (rollback)
        return DB::transaction(function () use ($userId, $requested, $payment) {

            // lockForUpdate bloquea las filas: si dos compradores piden la última copia
            // a la vez, el segundo espera y ve el stock ya actualizado (evita la sobreventa).
            // orderBy('id'): dos pedidos con las mismas películas bloquean en el mismo orden,
            // lo que evita que se queden esperando uno al otro (deadlock).
            $movies = Movie::whereIn('id', $requested->keys())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $total = 0.0;
            $lines = [];

            foreach ($requested as $movieId => $quantity) {
                /** @var Movie|null $movie */
                $movie = $movies->get($movieId);

                if (! $movie) {
                    throw (new ModelNotFoundException())->setModel(Movie::class, [$movieId]);
                }

                if ($movie->user_id === $userId) {
                    throw ValidationException::withMessages([
                        'items' => "No puedes comprar tu propia publicación: {$movie->title}.",
                    ]);
                }

                if ($movie->stock < $quantity) {
                    throw new InsufficientStockException($movie, $quantity); // responde 422
                }

                $movie->decrement('stock', $quantity);

                // El total lo calcula el servidor: si lo recibiéramos del cliente,
                // alguien podría mandar un total de 0.01.
                $total += round((float) $movie->price * $quantity, 2);

                // Se guarda el precio al momento de la compra, porque el vendedor
                // puede cambiarlo después.
                $lines[$movie->id] = [
                    'quantity'          => $quantity,
                    'price_at_purchase' => $movie->price,
                ];
            }

            $total = round($total, 2);

            // Pago simulado. Si lo rechazan, la excepción deshace el descuento de stock.
            $reference = $this->payments->charge($total, $payment);

            $order = Order::create([
                'user_id'           => $userId,
                'total_amount'      => $total,
                'status'            => OrderStatus::Pendiente,
                'payment_reference' => $reference,
                'paid_at'           => now(),
            ]);

            $order->movies()->attach($lines);

            // Un paquete por vendedor: cada uno lo envía por su cuenta
            $movies->pluck('user_id')->unique()->each(
                fn ($sellerId) => $order->shipments()->create([
                    'seller_id' => $sellerId,
                    'status'    => ShipmentStatus::Pendiente,
                ])
            );

            return $order->load(['movies', 'shipments']);
        });
    }

    /**
     * El vendedor marca SU paquete como enviado y se genera su número de guía.
     * Los paquetes de otros vendedores no se tocan.
     */
    public function ship(Order $order, User $seller): Order
    {
        return DB::transaction(function () use ($order, $seller) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            $shipment = $order->shipments()
                ->where('seller_id', $seller->id)
                ->lockForUpdate()
                ->first();

            // Si no tiene paquete en este pedido, no es su pedido
            if (! $shipment) {
                throw new AuthorizationException('Este pedido no incluye películas tuyas.');
            }

            if ($shipment->status !== ShipmentStatus::Pendiente) {
                throw ValidationException::withMessages([
                    'status' => 'Tu paquete ya no está pendiente de envío.',
                ]);
            }

            $shipment->update([
                'status'          => ShipmentStatus::Enviado,
                'tracking_number' => $this->newTrackingNumber(),
                'shipped_at'      => now(),
            ]);

            $order->refreshStatus();

            return $order->load(['movies', 'shipments']);
        });
    }

    /** El comprador confirma que recibió UN paquete (ya enviado). */
    public function receive(Order $order, int $shipmentId): Order
    {
        return DB::transaction(function () use ($order, $shipmentId) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            // findOrFail sobre la relación: el paquete tiene que pertenecer a ESTE pedido
            $shipment = $order->shipments()->lockForUpdate()->findOrFail($shipmentId);

            if ($shipment->status !== ShipmentStatus::Enviado) {
                throw ValidationException::withMessages([
                    'status' => 'Solo puedes confirmar paquetes que ya fueron enviados.',
                ]);
            }

            $shipment->update([
                'status'      => ShipmentStatus::Completado,
                'received_at' => now(),
            ]);

            $order->refreshStatus();

            return $order->load(['movies', 'shipments']);
        });
    }

    /**
     * Cancela el pedido y devuelve el stock, solo si NINGÚN paquete ha sido enviado.
     * Bloquea la fila para que una doble cancelación no devuelva el stock dos veces.
     */
    public function cancel(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $shipments = $order->shipments()->lockForUpdate()->get();

            $alreadyMoving = $shipments->contains(fn ($s) => $s->status !== ShipmentStatus::Pendiente);

            if ($order->status === OrderStatus::Cancelado || $alreadyMoving) {
                throw ValidationException::withMessages([
                    'status' => 'Solo se puede cancelar un pedido cuando ningún paquete ha sido enviado.',
                ]);
            }

            foreach ($order->movies as $movie) {
                $movie->increment('stock', $movie->pivot->quantity);
            }

            $order->shipments()->update(['status' => ShipmentStatus::Cancelado->value]);
            $order->update(['status' => OrderStatus::Cancelado]);

            return $order->load(['movies', 'shipments']);
        });
    }

    private function newTrackingNumber(): string
    {
        do {
            $number = 'MKT-'.strtoupper(Str::random(10));
        } while (OrderShipment::where('tracking_number', $number)->exists());

        return $number;
    }
}
