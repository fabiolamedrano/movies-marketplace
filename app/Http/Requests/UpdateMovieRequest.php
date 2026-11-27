<?php

namespace App\Http\Requests;

use App\Enums\MovieFormat;
use App\Http\Requests\Concerns\StripsHtml;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMovieRequest extends FormRequest
{
    use StripsHtml;

    protected function stripFields(): array
    {
        return ['title', 'genre', 'synopsis'];
    }

    public function authorize(): bool
    {
        return true; // la autorización real la hace MoviePolicy en el controlador
    }

    // "sometimes": en PUT/PATCH solo se valida lo que venga
    public function rules(): array
    {
        return [
            'title'    => ['sometimes', 'string', 'max:255'],
            'genre'    => ['sometimes', 'string', 'max:100'],
            'format'   => ['sometimes', Rule::enum(MovieFormat::class)],
            'price'    => ['sometimes', 'numeric', 'min:0.01', 'max:999999.99'],
            'stock'    => ['sometimes', 'integer', 'min:0'],
            'synopsis' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
