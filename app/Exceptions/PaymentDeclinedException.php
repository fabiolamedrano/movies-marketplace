<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * El pago fue rechazado. Se lanza dentro de la transacción del pedido,
 * así que el stock descontado se revierte solo.
 */
class PaymentDeclinedException extends Exception
{
    public function __construct()
    {
        parent::__construct('El pago fue rechazado. No se realizó ningún cargo ni se reservó stock.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }
}
