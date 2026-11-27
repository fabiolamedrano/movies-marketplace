<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_responses_carry_security_headers(): void
    {
        $this->getJson('/api/movies')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_errors_are_json_even_without_an_accept_header(): void
    {
        // Sin postJson/getJson: no se manda "Accept: application/json".
        // El middleware ForceJsonResponse lo agrega y evita la redirección HTML.
        $response = $this->get('/api/auth/me');

        $response->assertUnauthorized();
        $this->assertStringContainsString('application/json', $response->headers->get('Content-Type'));
    }

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        // Fija el límite en 5 aunque el .env tenga AUTH_THROTTLE más alto (por ejemplo para Postman)
        config(['marketplace.auth_attempts_per_minute' => 5]);

        $payload = ['email' => 'nadie@test.com', 'password' => 'incorrecta'];

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', $payload)->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', $payload)->assertStatus(429);
    }

    public function test_html_is_stripped_from_the_name_on_register(): void
    {
        $this->postJson('/api/auth/register', [
            'name'                  => '<script>alert(1)</script>Ana',
            'email'                 => 'ana@test.com',
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertCreated()->assertJsonPath('user.name', 'alert(1)Ana');
    }
}
