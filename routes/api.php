<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Ruta de diagnóstico inicial para saber si la API del Marketplace responde
Route::get('/', function (Request $request) {
    return response()->json(['live' => 'Movie Marketplace API is running'], 200);
});

// Módulo de Autenticación (registro, login, logout, perfil)
Route::prefix('auth')->group(function () {
    require __DIR__ . '/api.auth.php';
});

// Módulo de Películas (Catálogo en formato físico: Blu-ray, DVD, VHS)
Route::prefix('movies')->group(function () {
    require __DIR__ . '/api.movies.php';
});

// Módulo de Pedidos (compra, pago simulado, paquetes por vendedor, informes)
Route::prefix('orders')->group(function () {
    require __DIR__ . '/api.orders.php';
});

// Módulo de Administración (moderación de catálogo y usuarios)
Route::prefix('admin')->group(function () {
    require __DIR__ . '/api.admin.php';
});
