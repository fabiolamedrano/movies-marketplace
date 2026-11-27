<?php

use App\Http\Controllers\AdminController;
use Illuminate\Support\Facades\Route;

// 'admin' es el alias del middleware EnsureUserIsAdmin (se registra en bootstrap/app.php)
Route::middleware(['auth:sanctum', 'admin'])->group(function () {
    Route::get('users', [AdminController::class, 'users'])->name('admin.users');
    Route::patch('users/{userId}/suspend', [AdminController::class, 'suspend'])->whereNumber('userId')->name('admin.suspend');
    Route::patch('users/{userId}/restore', [AdminController::class, 'restore'])->whereNumber('userId')->name('admin.restore');
    Route::delete('movies/{movieId}', [AdminController::class, 'destroyMovie'])->whereNumber('movieId')->name('admin.movies.destroy');
});
