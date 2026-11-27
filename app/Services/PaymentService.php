<?php

namespace App\Services;

use App\Exceptions\PaymentDeclinedException;
use Illuminate\Support\Str;

/**
 * Pasarela de pago SIMULADA.
 *
 * Reglas de la simulación:
 *  - Tarjetas cuyo número termina en 0000 son rechazadas (sirve para demostrar el rollback).
 *  - Cualquier otra tarjeta válida se aprueba.
 *
 * Los datos de la tarjeta NUNCA se guardan ni se registran en logs: solo se devuelve
 * una referencia de pago que se almacena en el pedido.
 */
class PaymentService
{
    /**
     * @param  float  $amount   Monto a cobrar (en una pasarela real se enviaría tal cual)
     * @param  array{card_number:string, expiry:string, cvv:string}  $payment
     * @return string Referencia del pago aprobado
     *
     * @throws PaymentDeclinedException
     */
    public function charge(float $amount, array $payment): string
    {
        $number = preg_replace('/\D/', '', (string) $payment['card_number']);

        if ($amount <= 0 || str_ends_with($number, '0000')) {
            throw new PaymentDeclinedException();
        }

        return 'SIM-'.strtoupper(Str::random(12));
    }
}
