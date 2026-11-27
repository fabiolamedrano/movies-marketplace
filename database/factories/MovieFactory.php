<?php

namespace Database\Factories;

use App\Enums\MovieFormat;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Movie> */
class MovieFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id'  => User::factory(),
            'title'    => ucfirst(fake()->unique()->words(3, true)),
            'genre'    => fake()->randomElement(['Acción', 'Drama', 'Comedia', 'Terror', 'Ciencia ficción', 'Animación']),
            'format'   => fake()->randomElement(MovieFormat::cases()),
            'price'    => fake()->randomFloat(2, 5, 60),
            'stock'    => fake()->numberBetween(1, 15),
            'synopsis' => fake()->paragraph(),
        ];
    }

    public function outOfStock(): static
    {
        return $this->state(fn () => ['stock' => 0]);
    }
}
