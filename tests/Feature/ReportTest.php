<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * Laravel codifica 40.0 como 40 en el JSON, así que los montos "redondos" se comparan
 * con una función (==) en lugar de assertJsonPath estricto (int 40 !== float 40.0).
 */
class ReportTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    public function test_report_requires_a_token(): void
    {
        $this->getJson('/api/orders/seller/report')->assertUnauthorized();
    }

    public function test_report_counts_sales_and_ignores_cancelled_orders(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $uno = $this->movieOf($seller, ['title' => 'Uno', 'price' => 10, 'stock' => 20]);
        $dos = $this->movieOf($seller, ['title' => 'Dos', 'price' => 20, 'stock' => 20]);

        // Venta real: 2 x $10 + 1 x $20 = $40
        $this->orderFor($buyer, [
            ['movie_id' => $uno->id, 'quantity' => 2],
            ['movie_id' => $dos->id, 'quantity' => 1],
        ]);

        // Pedido cancelado: no debe contar
        $cancelled = $this->orderFor($buyer, [['movie_id' => $uno->id, 'quantity' => 5]]);
        app(OrderService::class)->cancel($cancelled);

        Sanctum::actingAs($seller);
        $this->getJson('/api/orders/seller/report')
            ->assertOk()
            ->assertJsonPath('orders_count', 1)
            ->assertJsonPath('units_sold', 3)
            ->assertJsonPath('revenue', fn ($v) => $v == 40)
            ->assertJsonPath('top_movies.0.title', 'Uno')
            ->assertJsonPath('top_movies.0.units', 2)
            ->assertJsonPath('shipments_by_status.pendiente', 1)
            ->assertJsonPath('shipments_by_status.cancelado', 1);
    }

    public function test_report_only_includes_the_sellers_own_sales(): void
    {
        $sellerA = User::factory()->create();
        $sellerB = User::factory()->create();
        $a = $this->movieOf($sellerA, ['price' => 10]);
        $b = $this->movieOf($sellerB, ['price' => 50]);

        $this->orderFor(User::factory()->create(), [
            ['movie_id' => $a->id, 'quantity' => 1],
            ['movie_id' => $b->id, 'quantity' => 1],
        ]);

        Sanctum::actingAs($sellerA);
        $this->getJson('/api/orders/seller/report')
            ->assertOk()
            ->assertJsonPath('units_sold', 1)
            ->assertJsonPath('revenue', fn ($v) => $v == 10);
    }

    public function test_user_without_sales_gets_an_empty_report(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/orders/seller/report')
            ->assertOk()
            ->assertJsonPath('units_sold', 0)
            ->assertJsonPath('revenue', fn ($v) => $v == 0)
            ->assertJsonCount(0, 'top_movies');
    }

    public function test_report_validates_the_date_range(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/orders/seller/report?from=abc')->assertJsonValidationErrors(['from']);
        $this->getJson('/api/orders/seller/report?from=2026-12-31&to=2026-01-01')->assertJsonValidationErrors(['to']);
    }
}