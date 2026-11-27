<?php

namespace Tests\Feature\Concerns;

use App\Models\Movie;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderService;
use Laravel\Sanctum\Sanctum;

trait BuildsOrders
{
    /** Tarjeta de prueba válida (pasa Luhn y no termina en 0000) */
    protected function payment(array $override = []): array
    {
        return array_merge(['card_number' => '4242424242424242', 'expiry' => '12/30', 'cvv' => '123'], $override);
    }

    protected function movieOf(User $seller, array $attrs = []): Movie
    {
        return Movie::factory()->for($seller, 'seller')->create(array_merge(['price' => 10, 'stock' => 10], $attrs));
    }

    /** Crea un pedido directamente con el service (más rápido que pasar por HTTP) */
    protected function orderFor(User $buyer, array $items, ?array $payment = null): Order
    {
        return app(OrderService::class)->create($buyer->id, $items, $payment ?? $this->payment());
    }

    /** Hace el pedido por HTTP, como lo haría Postman */
    protected function postOrder(User $buyer, array $items, ?array $payment = null)
    {
        Sanctum::actingAs($buyer);

        return $this->postJson('/api/orders', ['items' => $items, 'payment' => $payment ?? $this->payment()]);
    }
}
