<?php

namespace App\Http\Requests;

use App\Enums\SellerType;
use App\Http\Requests\Concerns\StripsHtml;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    use StripsHtml;

    protected function stripFields(): array
    {
        return ['name'];
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // 'role' no está aquí a propósito: nadie puede registrarse como administrador
        return [
            'name'        => ['required', 'string', 'max:255'],
            'email'       => ['required', 'email', 'max:255', 'unique:users,email'],
            'password'    => ['required', 'confirmed', Password::defaults()],
            'seller_type' => ['sometimes', Rule::enum(SellerType::class)],
        ];
    }
}
