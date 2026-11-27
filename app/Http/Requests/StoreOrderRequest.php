<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Se aceptan espacios o guiones en el número de tarjeta ("4242 4242 ...") */
    protected function prepareForValidation(): void
    {
        $payment = $this->input('payment');

        if (is_array($payment) && is_string($payment['card_number'] ?? null)) {
            $payment['card_number'] = preg_replace('/[\s-]/', '', $payment['card_number']);
            $this->merge(['payment' => $payment]);
        }
    }

    public function rules(): array
    {
        return [
            'items'            => ['required', 'array', 'min:1'],
            // whereNull('deleted_at'): una película eliminada (soft delete) no se puede comprar
            'items.*.movie_id' => ['required', 'integer', Rule::exists('movies', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.config('marketplace.max_quantity_per_item')],

            // Pago simulado. Estos datos se usan solo para el cobro y no se guardan.
            'payment'             => ['required', 'array'],
            'payment.card_number' => ['bail', 'required', 'string', 'regex:/^\d{13,19}$/', $this->luhnRule()],
            'payment.expiry'      => ['bail', 'required', 'regex:/^(0[1-9]|1[0-2])\/\d{2}$/', $this->notExpiredRule()],
            'payment.cvv'         => ['required', 'regex:/^\d{3,4}$/'],
        ];
    }

    /** Algoritmo de Luhn: detecta números de tarjeta mal escritos */
    private function luhnRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $sum = 0;
            $double = false;

            for ($i = strlen($value) - 1; $i >= 0; $i--) {
                $digit = (int) $value[$i];

                if ($double) {
                    $digit *= 2;
                    $digit -= $digit > 9 ? 9 : 0;
                }

                $sum += $digit;
                $double = ! $double;
            }

            if ($sum % 10 !== 0) {
                $fail('El número de tarjeta no es válido.');
            }
        };
    }

    private function notExpiredRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            [$month, $year] = explode('/', $value);

            // La tarjeta vale hasta el último día del mes de vencimiento
            $expires = Carbon::createFromDate(2000 + (int) $year, (int) $month, 1)->endOfMonth();

            if ($expires->isPast()) {
                $fail('La tarjeta está vencida.');
            }
        };
    }
}
