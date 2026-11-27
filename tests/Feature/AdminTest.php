<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\BuildsOrders;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    public function test_guest_and_regular_users_cannot_use_admin_routes(): void
    {
        $this->getJson('/api/admin/users')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/admin/users')->assertForbidden();
    }

    public function test_admin_lists_users(): void
    {
        User::factory()->count(3)->create();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'email', 'role']]]);
    }

    public function test_admin_can_remove_any_movie_but_regular_sellers_cannot_remove_others(): void
    {
        $movie = $this->movieOf(User::factory()->create());

        Sanctum::actingAs(User::factory()->create());
        $this->deleteJson("/api/movies/{$movie->id}")->assertForbidden();
        $this->deleteJson("/api/admin/movies/{$movie->id}")->assertForbidden();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->deleteJson("/api/admin/movies/{$movie->id}")->assertNoContent();
        $this->assertSoftDeleted('movies', ['id' => $movie->id]);
    }

    public function test_admin_moderates_via_the_normal_delete_route_but_cannot_edit_others_movies(): void
    {
        $movie = $this->movieOf(User::factory()->create());

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->putJson("/api/movies/{$movie->id}", ['price' => 1])->assertForbidden(); // no edita lo ajeno
        $this->deleteJson("/api/movies/{$movie->id}")->assertNoContent();               // pero sí lo modera
    }

    public function test_suspending_blocks_login_and_revokes_tokens_and_restoring_reverts_it(): void
    {
        $user = User::factory()->create(['email' => 'ana@test.com']);
        $user->createToken('api');
        $this->assertDatabaseCount('personal_access_tokens', 1);

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->patchJson("/api/admin/users/{$user->id}/suspend")->assertOk();

        $this->assertNotNull($user->fresh()->suspended_at);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson('/api/auth/login', ['email' => 'ana@test.com', 'password' => 'Password123!'])
            ->assertForbidden();

        $this->patchJson("/api/admin/users/{$user->id}/restore")->assertOk();
        $this->assertNull($user->fresh()->suspended_at);
        $this->postJson('/api/auth/login', ['email' => 'ana@test.com', 'password' => 'Password123!'])
            ->assertOk();
    }

    public function test_an_admin_cannot_be_suspended(): void
    {
        $other = User::factory()->admin()->create();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->patchJson("/api/admin/users/{$other->id}/suspend")->assertUnprocessable();
    }
}
