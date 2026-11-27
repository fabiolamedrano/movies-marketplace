<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsOrders;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    public function test_guest_cannot_order(): void
    {
        $this->postJson('/api/orders', [
            'items'   => [['movie_id' => 1, 'quantity' => 1]],
            'payment' => $this->payment(),
        ])->assertUnauthorized();
    }

    public function test_purchase_discounts_stock_and_server_computes_the_total(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $movie = $this->movieOf($seller, ['price' => 19.99, 'stock' => 10]);

        $this->postOrder($buyer, [['movie_id' => $movie->id, 'quantity' => 2]])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pendiente')
            ->assertJsonPath('data.total_amount', 39.98) // 2 x 19.99, calculado por el servidor
            ->assertJsonCount(1, 'data.items')
            ->assertJsonCount(1, 'data.shipments')
            ->assertJsonMissingPath('data.payment'); // los datos de la tarjeta nunca vuelven

        $this->assertSame(8, $movie->fresh()->stock);
        $this->assertStringStartsWith('SIM-', Order::first()->payment_reference);
    }

    public function test_price_is_frozen_at_purchase_time(): void
    {
        $buyer = User::factory()->create();
        $movie = $this->movieOf(User::factory()->create(), ['price' => 10]);
        $order = $this->orderFor($buyer, [['movie_id' => $movie->id, 'quantity' => 1]]);

        $movie->update(['price' => 99]); // el vendedor sube el precio después

        $pivot = $order->fresh()->movies->first()->pivot;
        $this->assertEquals(10.0, (float) $pivot->price_at_purchase);
    }

    public function test_repeated_movies_in_the_same_order_are_merged(): void
    {
        $movie = $this->movieOf(User::factory()->create(), ['stock' => 10]);

        $this->postOrder(User::factory()->create(), [
            ['movie_id' => $movie->id, 'quantity' => 1],
            ['movie_id' => $movie->id, 'quantity' => 2],
        ])->assertCreated()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.quantity', 3);
    }

    public function test_insufficient_stock_is_rejected_and_nothing_changes(): void
    {
        $movie = $this->movieOf(User::factory()->create(), ['stock' => 1]);

        $response = $this->postOrder(User::factory()->create(), [['movie_id' => $movie->id, 'quantity' => 5]]);

        $response->assertUnprocessable();
        $this->assertStringContainsString('Stock insuficiente', $response->json('message'));
        $this->assertSame(1, $movie->fresh()->stock);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_the_last_copy_can_only_be_sold_once(): void
    {
        // Nota: esto comprueba la lógica de stock en secuencia. La concurrencia REAL
        // (dos peticiones simultáneas) la cubre lockForUpdate en MySQL.
        $movie = $this->movieOf(User::factory()->create(), ['stock' => 1]);
        $item = [['movie_id' => $movie->id, 'quantity' => 1]];

        $this->postOrder(User::factory()->create(), $item)->assertCreated();
        $this->postOrder(User::factory()->create(), $item)->assertUnprocessable();

        $this->assertSame(0, $movie->fresh()->stock);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_seller_cannot_buy_their_own_movie(): void
    {
        $seller = User::factory()->create();
        $movie = $this->movieOf($seller);

        $this->postOrder($seller, [['movie_id' => $movie->id, 'quantity' => 1]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);
    }

    public function test_declined_payment_rolls_back_the_stock(): void
    {
        $movie = $this->movieOf(User::factory()->create(), ['stock' => 10]);

        // Tarjeta de prueba válida (Luhn) que la simulación rechaza (termina en 0000)
        $response = $this->postOrder(
            User::factory()->create(),
            [['movie_id' => $movie->id, 'quantity' => 2]],
            $this->payment(['card_number' => '4000000000020000']),
        );

        $response->assertUnprocessable();
        $this->assertStringContainsString('rechazado', $response->json('message'));
        $this->assertSame(10, $movie->fresh()->stock); // rollback: el stock no se tocó
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_payment_data_is_validated(): void
    {
        $movie = $this->movieOf(User::factory()->create());
        $item = [['movie_id' => $movie->id, 'quantity' => 1]];
        $buyer = User::factory()->create();

        $this->postOrder($buyer, $item, $this->payment(['card_number' => '4242424242424241']))
            ->assertJsonValidationErrors(['payment.card_number']); // falla Luhn

        $this->postOrder($buyer, $item, $this->payment(['expiry' => '01/20']))
            ->assertJsonValidationErrors(['payment.expiry']); // vencida

        $this->postOrder($buyer, $item, $this->payment(['cvv' => '1']))
            ->assertJsonValidationErrors(['payment.cvv']);

        \Laravel\Sanctum\Sanctum::actingAs($buyer);
        $this->postJson('/api/orders', ['items' => $item])->assertJsonValidationErrors(['payment']);
    }

    public function test_items_are_validated(): void
    {
        $buyer = User::factory()->create();
        $movie = $this->movieOf(User::factory()->create());

        $this->postOrder($buyer, [])->assertJsonValidationErrors(['items']);
        $this->postOrder($buyer, [['movie_id' => $movie->id, 'quantity' => 0]])
            ->assertJsonValidationErrors(['items.0.quantity']);
        $this->postOrder($buyer, [['movie_id' => 99999, 'quantity' => 1]])
            ->assertJsonValidationErrors(['items.0.movie_id']);
    }

    public function test_a_deleted_movie_cannot_be_bought(): void
    {
        $movie = $this->movieOf(User::factory()->create());
        $movie->delete();

        $this->postOrder(User::factory()->create(), [['movie_id' => $movie->id, 'quantity' => 1]])
            ->assertJsonValidationErrors(['items.0.movie_id']);
    }

    public function test_buyer_lists_only_their_own_orders(): void
    {
        $movie = $this->movieOf(User::factory()->create());
        $buyer = User::factory()->create();
        $this->orderFor($buyer, [['movie_id' => $movie->id, 'quantity' => 1]]);
        $this->orderFor(User::factory()->create(), [['movie_id' => $movie->id, 'quantity' => 1]]);

        \Laravel\Sanctum\Sanctum::actingAs($buyer);
        $this->getJson('/api/orders')->assertOk()->assertJsonCount(1, 'data');
    }
}
