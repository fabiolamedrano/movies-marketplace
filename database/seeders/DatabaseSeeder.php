<?php

namespace Database\Seeders;

use App\Enums\SellerType;
use App\Models\Movie;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Database\Seeder;

/**
 * Datos de prueba para demostrar el proyecto:  php artisan migrate:fresh --seed
 *
 * Cuentas creadas:
 *   admin@marketplace.test       / Admin123!      (administrador)
 *   vendedor1@marketplace.test   / Password123!   (vendedor particular)
 *   vendedor2@marketplace.test   / Password123!   (distribuidora)
 *   comprador1@marketplace.test  / Password123!
 *   comprador2@marketplace.test  / Password123!
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->admin()->create([
            'name'     => 'Administrador',
            'email'    => 'admin@marketplace.test',
            'password' => 'Admin123!',
        ]);

        $seller1 = User::factory()->create([
            'name'        => 'Vendedor Uno',
            'email'       => 'vendedor1@marketplace.test',
            'seller_type' => SellerType::Particular,
        ]);

        $seller2 = User::factory()->distribuidora()->create([
            'name'  => 'Distribuidora Cine',
            'email' => 'vendedor2@marketplace.test',
        ]);

        $buyer1 = User::factory()->create(['name' => 'Comprador Uno', 'email' => 'comprador1@marketplace.test']);
        $buyer2 = User::factory()->create(['name' => 'Comprador Dos', 'email' => 'comprador2@marketplace.test']);

        // 6 películas por vendedor, todas con stock suficiente para los pedidos de ejemplo
        Movie::factory()->count(6)->for($seller1, 'seller')->create(['stock' => 10]);
        Movie::factory()->count(6)->for($seller2, 'seller')->create(['stock' => 10]);

        // Pedidos de ejemplo creados con el MISMO service que usa la API
        // (así el stock, los totales y los paquetes quedan coherentes)
        $orders = app(OrderService::class);
        $payment = ['card_number' => '4242424242424242', 'expiry' => '12/30', 'cvv' => '123'];

        $movieA = $seller1->movies()->first();
        $movieB = $seller2->movies()->first();

        // Pedido de un solo vendedor, ya enviado
        $single = $orders->create($buyer1->id, [['movie_id' => $movieA->id, 'quantity' => 2]], $payment);
        $orders->ship($single, $seller1);

        // Pedido con DOS vendedores: solo el vendedor 1 ha enviado su paquete (estado "parcial")
        $mixed = $orders->create($buyer2->id, [
            ['movie_id' => $movieA->id, 'quantity' => 1],
            ['movie_id' => $movieB->id, 'quantity' => 1],
        ], $payment);
        $orders->ship($mixed, $seller1);
    }
}
