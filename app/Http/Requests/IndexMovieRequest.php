<?php

namespace App\Http\Requests;

use App\Enums\MovieFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Valida los filtros del catálogo. */
class IndexMovieRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'format'         => ['nullable', Rule::enum(MovieFormat::class)],
            'genre'          => ['nullable', 'string', 'max:100'],
            'search'         => ['nullable', 'string', 'max:100'],
            'only_available' => ['nullable', 'boolean'],
            'per_page'       => ['nullable', 'integer', 'min:1', 'max:'.config('marketplace.max_per_page')],
            'page'           => ['nullable', 'integer', 'min:1'],
        ];
    }
}
