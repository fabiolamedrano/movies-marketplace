<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_admin_who_can_log_in(): void
    {
        $this->artisan('marketplace:create-admin', ['email' => 'jefe@test.com', 'password' => 'Admin123!'])
            ->assertSuccessful();

        $this->assertSame(UserRole::Admin, User::where('email', 'jefe@test.com')->first()->role);

        $this->postJson('/api/auth/login', ['email' => 'jefe@test.com', 'password' => 'Admin123!'])
            ->assertOk()
            ->assertJsonPath('user.role', 'admin');
    }

    public function test_it_promotes_an_existing_user_without_touching_their_password(): void
    {
        $user = User::factory()->create(['email' => 'ana@test.com']); // contraseña: Password123!

        $this->artisan('marketplace:create-admin', ['email' => 'ana@test.com', 'password' => 'Otra12345!'])
            ->assertSuccessful();

        $this->assertSame(UserRole::Admin, $user->fresh()->role);
        $this->postJson('/api/auth/login', ['email' => 'ana@test.com', 'password' => 'Password123!'])->assertOk();
    }

    public function test_it_rejects_a_short_password(): void
    {
        $this->artisan('marketplace:create-admin', ['email' => 'jefe@test.com', 'password' => '123'])
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
