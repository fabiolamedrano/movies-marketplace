<?php

use App\Http\Controllers\OrderController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::get('live', function () {
    return response()->json(['service' => 'orders', 'live' => 'is running'], 200);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get("", [OrderController::class, 'index'])->name('orders.index');                    // mis compras
    Route::get("seller", [OrderController::class, 'sellerOrders'])->name('orders.seller');      // pedidos con mi paquete
    Route::get("seller/report", [ReportController::class, 'sales'])->name('orders.report');     // informe de ventas
    Route::get("{orderId}", [OrderController::class, 'find'])->whereNumber('orderId')->name('orders.find');
    Route::post("", [OrderController::class, 'store'])->name('orders.store');

    // Cada vendedor envía SU paquete; el comprador confirma cada recepción
    Route::patch("{orderId}/ship", [OrderController::class, 'ship'])
        ->whereNumber('orderId')->name('orders.ship');
    Route::patch("{orderId}/shipments/{shipmentId}/receive", [OrderController::class, 'receive'])
        ->whereNumber(['orderId', 'shipmentId'])->name('orders.receive');
    Route::patch("{orderId}/cancel", [OrderController::class, 'cancel'])
        ->whereNumber('orderId')->name('orders.cancel');
});
