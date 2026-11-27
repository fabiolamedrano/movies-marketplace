<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

// throttle:auth -> pocos intentos por minuto (límite definido en AppServiceProvider)
Route::post('register', [AuthController::class, 'register'])->middleware('throttle:auth');
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('me', [AuthController::class, 'me']);
});
