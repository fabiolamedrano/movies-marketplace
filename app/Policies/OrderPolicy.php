<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    // Lo ve el comprador o un vendedor que tiene un paquete dentro del pedido
    public function view(User $user, Order $order): bool
    {
        return $order->user_id === $user->id
            || $order->shipments()->where('seller_id', $user->id)->exists();
    }

    // Solo el comprador cancela
    public function cancel(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }

    // Solo el comprador confirma que recibió un paquete
    public function receive(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }
}
