<?php

namespace App\Http\Requests;

use App\Enums\MovieFormat;
use App\Http\Requests\Concerns\StripsHtml;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMovieRequest extends FormRequest
{
    use StripsHtml; // limpia etiquetas HTML antes de validar (defensa contra XSS)

    // Campos de texto libre que un atacante podría usar para inyectar <script>
    protected function stripFields(): array
    {
        return ['title', 'genre', 'synopsis'];
    }

    public function authorize(): bool
    {
        return true;
    }

    // No hay 'user_id': el vendedor es siempre el usuario del token
    public function rules(): array
    {
        return [
            'title'    => ['required', 'string', 'max:255'],
            'genre'    => ['required', 'string', 'max:100'],
            // El formato se valida contra el enum: solo Bluray, DVD o VHS
            'format'   => ['required', Rule::enum(MovieFormat::class)],
            'price'    => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'stock'    => ['required', 'integer', 'min:0'],
            'synopsis' => ['nullable', 'string'],
        ];
    }
}
