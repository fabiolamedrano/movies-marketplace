<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * Nota: Laravel codifica 40.0 como 40 en el JSON, así que los montos "redondos" se comparan
 * con una función (==) en lugar de assertJsonPath estricto (int 40 !== float 40.0).
 */
class ShipmentTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    /** Pedido con películas de DOS vendedores: A (2 x $10) y B (1 x $20) */
    private function mixedOrder(): array
    {
        $sellerA = User::factory()->create();
        $sellerB = User::factory()->create();
        $buyer = User::factory()->create();
        $a = $this->movieOf($sellerA, ['price' => 10, 'stock' => 10]);
        $b = $this->movieOf($sellerB, ['price' => 20, 'stock' => 10]);

        $order = $this->orderFor($buyer, [
            ['movie_id' => $a->id, 'quantity' => 2],
            ['movie_id' => $b->id, 'quantity' => 1],
        ]);

        return [$order, $buyer, $sellerA, $sellerB, $a, $b];
    }

    private function shipmentOf(Order $order, User $seller)
    {
        return $order->shipments()->where('seller_id', $seller->id)->firstOrFail();
    }

    public function test_one_shipment_is_created_per_seller(): void
    {
        [$order, , $sellerA, $sellerB] = $this->mixedOrder();

        $this->assertDatabaseCount('order_shipments', 2);
        $this->assertDatabaseHas('order_shipments', ['order_id' => $order->id, 'seller_id' => $sellerA->id]);
        $this->assertDatabaseHas('order_shipments', ['order_id' => $order->id, 'seller_id' => $sellerB->id]);
    }

    public function test_each_seller_ships_only_their_own_package(): void
    {
        [$order, , $sellerA, $sellerB] = $this->mixedOrder();

        Sanctum::actingAs($sellerA);
        $response = $this->patchJson("/api/orders/{$order->id}/ship")
            ->assertOk()
            ->assertJsonPath('data.status', 'parcial') // falta el paquete del vendedor B
            ->assertJsonPath('data.shipments.0.status', 'enviado');

        $this->assertStringStartsWith('MKT-', $response->json('data.shipments.0.tracking_number'));
        $this->assertSame(ShipmentStatus::Enviado, $this->shipmentOf($order, $sellerA)->status);
        $this->assertSame(ShipmentStatus::Pendiente, $this->shipmentOf($order, $sellerB)->status);
    }

    public function test_order_is_shipped_when_all_packages_are_shipped(): void
    {
        [$order, , $sellerA, $sellerB] = $this->mixedOrder();

        Sanctum::actingAs($sellerA);
        $this->patchJson("/api/orders/{$order->id}/ship")->assertOk();
        Sanctum::actingAs($sellerB);
        $this->patchJson("/api/orders/{$order->id}/ship")->assertOk()->assertJsonPath('data.status', 'enviado');

        $this->assertSame(OrderStatus::Enviado, $order->fresh()->status);
    }

    public function test_only_sellers_with_a_package_can_ship(): void
    {
        [$order, $buyer] = $this->mixedOrder();

        Sanctum::actingAs(User::factory()->create()); // vendedor ajeno al pedido
        $this->patchJson("/api/orders/{$order->id}/ship")->assertForbidden();

        Sanctum::actingAs($buyer); // el comprador tampoco envía
        $this->patchJson("/api/orders/{$order->id}/ship")->assertForbidden();
    }

    public function test_a_package_cannot_be_shipped_twice(): void
    {
        [$order, , $sellerA] = $this->mixedOrder();

        Sanctum::actingAs($sellerA);
        $this->patchJson("/api/orders/{$order->id}/ship")->assertOk();
        $this->patchJson("/api/orders/{$order->id}/ship")->assertUnprocessable();
    }

    public function test_a_seller_only_sees_their_own_part_of_the_order(): void
    {
        [$order, $buyer, $sellerA] = $this->mixedOrder();

        Sanctum::actingAs($sellerA);
        $this->getJson("/api/orders/{$order->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonCount(1, 'data.shipments')
            ->assertJsonPath('data.subtotal', fn ($v) => $v == 20)
            ->assertJsonMissingPath('data.total_amount'); // el total y el pago son del comprador

        Sanctum::actingAs($buyer);
        $this->getJson("/api/orders/{$order->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonCount(2, 'data.shipments')
            ->assertJsonPath('data.total_amount', fn ($v) => $v == 40);
    }

    public function test_a_stranger_cannot_view_the_order(): void
    {
        [$order] = $this->mixedOrder();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/orders/{$order->id}")->assertForbidden();
    }

    public function test_buyer_confirms_each_package_until_the_order_is_completed(): void
    {
        [$order, $buyer, $sellerA, $sellerB] = $this->mixedOrder();
        $shipA = $this->shipmentOf($order, $sellerA);
        $shipB = $this->shipmentOf($order, $sellerB);

        // Aún no se envió nada: no se puede confirmar recepción
        Sanctum::actingAs($buyer);
        $this->patchJson("/api/orders/{$order->id}/shipments/{$shipA->id}/receive")->assertUnprocessable();

        // El vendedor A envía y el comprador confirma ese paquete
        Sanctum::actingAs($sellerA);
        $this->patchJson("/api/orders/{$order->id}/ship")->assertOk();
        Sanctum::actingAs($buyer);
        $this->patchJson("/api/orders/{$order->id}/shipments/{$shipA->id}/receive")
            ->assertOk()
            ->assertJsonPath('data.status', 'parcial'); // el paquete B sigue pendiente

        // El vendedor B envía y el comprador confirma el segundo paquete
        Sanctum::actingAs($sellerB);
        $this->patchJson("/api/orders/{$order->id}/ship")->assertOk()->assertJsonPath('data.status', 'enviado');
        Sanctum::actingAs($buyer);
        $this->patchJson("/api/orders/{$order->id}/shipments/{$shipB->id}/receive")
            ->assertOk()
            ->assertJsonPath('data.status', 'completado');
    }

    public function test_only_the_buyer_can_confirm_receipt(): void
    {
        [$order, , $sellerA] = $this->mixedOrder();
        $shipA = $this->shipmentOf($order, $sellerA);

        Sanctum::actingAs($sellerA);
        $this->patchJson("/api/orders/{$order->id}/ship")->assertOk();
        $this->patchJson("/api/orders/{$order->id}/shipments/{$shipA->id}/receive")->assertForbidden();
    }

    public function test_a_shipment_from_another_order_is_not_found(): void
    {
        [$order] = $this->mixedOrder();
        [, $otherBuyer, $otherSellerA] = $this->mixedOrder();
        $otherOrder = $otherSellerA->shipments()->first()->order;
        $foreignShipment = $otherOrder->shipments()->first();

        Sanctum::actingAs($order->buyer);
        $this->patchJson("/api/orders/{$order->id}/shipments/{$foreignShipment->id}/receive")->assertNotFound();
    }

    public function test_cancelling_before_any_shipment_returns_the_stock(): void
    {
        [$order, $buyer, , , $a, $b] = $this->mixedOrder();
        $this->assertSame(8, $a->fresh()->stock);
        $this->assertSame(9, $b->fresh()->stock);

        Sanctum::actingAs($buyer);
        $this->patchJson("/api/orders/{$order->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelado');

        $this->assertSame(10, $a->fresh()->stock);
        $this->assertSame(10, $b->fresh()->stock);
        $this->assertSame(0, $order->shipments()->where('status', '!=', 'cancelado')->count());

        // Cancelar otra vez no debe devolver el stock dos veces
        $this->patchJson("/api/orders/{$order->id}/cancel")->assertUnprocessable();
        $this->assertSame(10, $a->fresh()->stock);
    }

    public function test_cannot_cancel_once_a_package_has_been_shipped(): void
    {
        [$order, $buyer, $sellerA, , $a] = $this->mixedOrder();

        Sanctum::actingAs($sellerA);
        $this->patchJson("/api/orders/{$order->id}/ship")->assertOk();

        Sanctum::actingAs($buyer);
        $this->patchJson("/api/orders/{$order->id}/cancel")->assertUnprocessable();
        $this->assertSame(8, $a->fresh()->stock); // el stock no se devolvió
    }

    public function test_only_the_buyer_can_cancel(): void
    {
        [$order, , $sellerA] = $this->mixedOrder();

        Sanctum::actingAs($sellerA);
        $this->patchJson("/api/orders/{$order->id}/cancel")->assertForbidden();

        Sanctum::actingAs(User::factory()->create());
        $this->patchJson("/api/orders/{$order->id}/cancel")->assertForbidden();
    }

    public function test_seller_lists_only_orders_that_include_their_package(): void
    {
        [, , $sellerA] = $this->mixedOrder();
        $this->mixedOrder(); // pedido de otros vendedores

        Sanctum::actingAs($sellerA);
        $this->getJson('/api/orders/seller')->assertOk()->assertJsonCount(1, 'data');
    }
}