<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    /** Mis compras */
    public function index(Request $request): AnonymousResourceCollection
    {
        return OrderResource::collection($this->orders->listForUser($request->user()->id));
    }

    /** Pedidos que incluyen un paquete mío como vendedor */
    public function sellerOrders(Request $request): AnonymousResourceCollection
    {
        return OrderResource::collection($this->orders->listForSeller($request->user()->id));
    }

    public function find(int $orderId): OrderResource
    {
        $order = $this->orders->find($orderId);
        Gate::authorize('view', $order);

        return new OrderResource($order);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $order = $this->orders->create(
            $request->user()->id,
            $request->validated('items'),
            $request->validated('payment'),
        );

        return (new OrderResource($order))->response()->setStatusCode(201);
    }

    /** El vendedor marca SU paquete como enviado */
    public function ship(Request $request, int $orderId): OrderResource
    {
        $order = Order::findOrFail($orderId);

        return new OrderResource($this->orders->ship($order, $request->user()));
    }

    /** El comprador confirma que recibió un paquete */
    public function receive(int $orderId, int $shipmentId): OrderResource
    {
        $order = Order::findOrFail($orderId);
        Gate::authorize('receive', $order);

        return new OrderResource($this->orders->receive($order, $shipmentId));
    }

    public function cancel(int $orderId): OrderResource
    {
        $order = Order::findOrFail($orderId);
        Gate::authorize('cancel', $order);

        return new OrderResource($this->orders->cancel($order));
    }
}
