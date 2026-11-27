<?php

namespace Tests\Feature;

use App\Models\Movie;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\BuildsOrders;
use Tests\TestCase;

class MovieTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    private function validPayload(array $override = []): array
    {
        return array_merge([
            'title'    => 'Matrix',
            'genre'    => 'Ciencia ficción',
            'format'   => 'DVD',
            'price'    => 15.50,
            'stock'    => 5,
            'synopsis' => 'Un hacker descubre la verdad.',
        ], $override);
    }

    public function test_guest_cannot_create_a_movie(): void
    {
        $this->postJson('/api/movies', $this->validPayload())->assertUnauthorized();
    }

    public function test_seller_creates_a_movie_and_is_always_the_owner(): void
    {
        $seller = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($seller);

        // Intenta asignarla a otro usuario: el user_id del body debe ignorarse
        $this->postJson('/api/movies', $this->validPayload(['user_id' => $other->id]))
            ->assertCreated()
            ->assertJsonPath('data.seller_id', $seller->id);

        $this->assertDatabaseHas('movies', ['title' => 'Matrix', 'user_id' => $seller->id]);
    }

    public function test_invalid_data_is_rejected_with_details(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/movies', $this->validPayload([
            'title' => '', 'format' => 'BetaMax', 'price' => -5, 'stock' => -1,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['title', 'format', 'price', 'stock']);
    }

    public function test_html_is_stripped_from_text_fields_xss(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/movies', $this->validPayload([
            'title'    => '<script>alert(1)</script>Matrix',
            'synopsis' => '<img src=x onerror=alert(1)>Texto limpio',
        ]))->assertCreated()
            ->assertJsonPath('data.title', 'alert(1)Matrix')
            ->assertJsonPath('data.synopsis', 'Texto limpio');
    }

    public function test_only_the_owner_can_update_a_movie(): void
    {
        $seller = User::factory()->create();
        $movie = $this->movieOf($seller, ['price' => 10]);

        Sanctum::actingAs(User::factory()->create()); // otro usuario
        $this->putJson("/api/movies/{$movie->id}", ['price' => 1])->assertForbidden();

        Sanctum::actingAs($seller);
        $this->putJson("/api/movies/{$movie->id}", ['price' => 19.99, 'stock' => 3])
            ->assertOk()
            ->assertJsonPath('data.price', 19.99)
            ->assertJsonPath('data.stock', 3);
    }

    public function test_catalog_filters_by_format_and_validates_the_filter(): void
    {
        $seller = User::factory()->create();
        $this->movieOf($seller, ['format' => 'DVD']);
        $this->movieOf($seller, ['format' => 'VHS']);

        $this->getJson('/api/movies?format=DVD')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/movies?format=BetaMax')->assertUnprocessable();
    }

    public function test_search_treats_sql_injection_as_plain_text(): void
    {
        $this->movieOf(User::factory()->create(), ['title' => 'Matrix']);

        $this->getJson('/api/movies?'.http_build_query(['search' => "' OR 1=1 --"]))
            ->assertOk()
            ->assertJsonCount(0, 'data'); // no devuelve el catálogo completo
    }

    public function test_search_wildcards_are_escaped(): void
    {
        $this->movieOf(User::factory()->create(), ['title' => 'Matrix']);

        // Un "%" suelto actuaría como comodín y devolvería todo; escapado no encuentra nada
        $this->getJson('/api/movies?search=%25')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_deleting_a_sold_movie_keeps_the_order_history(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $movie = $this->movieOf($seller);
        $order = $this->orderFor($buyer, [['movie_id' => $movie->id, 'quantity' => 1]]);

        Sanctum::actingAs($seller);
        $this->deleteJson("/api/movies/{$movie->id}")->assertNoContent();
        $this->assertSoftDeleted('movies', ['id' => $movie->id]);

        // Ya no está en el catálogo...
        $this->getJson("/api/movies/{$movie->id}")->assertNotFound();

        // ...pero el pedido conserva su historial
        Sanctum::actingAs($buyer);
        $this->getJson("/api/orders/{$order->id}")->assertOk()->assertJsonCount(1, 'data.items');
    }

    public function test_suspended_sellers_do_not_appear_in_the_catalog(): void
    {
        $this->movieOf(User::factory()->suspended()->create());
        $this->movieOf(User::factory()->create());

        $this->getJson('/api/movies')->assertOk()->assertJsonCount(1, 'data');
    }
}
