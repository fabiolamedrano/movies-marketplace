<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function registerPayload(array $override = []): array
    {
        return array_merge([
            'name'                  => 'Ana',
            'email'                 => 'ana@test.com',
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
        ], $override);
    }

    public function test_register_returns_token_and_never_exposes_the_password(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload())
            ->assertCreated()
            ->assertJsonStructure(['user' => ['id', 'name', 'email'], 'token'])
            ->assertJsonMissingPath('user.password');

        $this->assertNotSame('Password123!', User::first()->password); // se guarda cifrada
    }

    public function test_nobody_can_register_as_admin(): void
    {
        $this->postJson('/api/auth/register', $this->registerPayload(['role' => 'admin']))->assertCreated();

        $this->assertSame(UserRole::User, User::first()->role);
    }

    public function test_register_rejects_invalid_data(): void
    {
        $this->postJson('/api/auth/register', ['name' => 'X', 'email' => 'no-es-email', 'password' => '123'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_with_wrong_password_gives_401(): void
    {
        User::factory()->create(['email' => 'ana@test.com']);

        $this->postJson('/api/auth/login', ['email' => 'ana@test.com', 'password' => 'incorrecta'])
            ->assertUnauthorized();
    }

    public function test_login_works_with_correct_credentials(): void
    {
        User::factory()->create(['email' => 'ana@test.com']); // la factory usa Password123!

        $this->postJson('/api/auth/login', ['email' => 'ana@test.com', 'password' => 'Password123!'])
            ->assertOk()
            ->assertJsonStructure(['token']);
    }

    public function test_suspended_user_cannot_log_in(): void
    {
        User::factory()->suspended()->create(['email' => 'ana@test.com']);

        $this->postJson('/api/auth/login', ['email' => 'ana@test.com', 'password' => 'Password123!'])
            ->assertForbidden();
    }

    public function test_me_requires_a_token(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }
}
