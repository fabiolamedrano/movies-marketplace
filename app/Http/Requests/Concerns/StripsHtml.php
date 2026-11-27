<?php

namespace App\Http\Requests\Concerns;

/**
 * Defensa contra XSS: elimina las etiquetas HTML de los campos de texto libre
 * Antes de validar, para que lo que se guarde ya esté limpio.
 * No se aplica a contraseñas ni a campos que no son texto libre.
 */
trait StripsHtml
{
    /** @return list<string> campos de texto a limpiar */
    abstract protected function stripFields(): array;

    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach ($this->stripFields() as $field) {
            if (is_string($this->input($field))) {
                $clean[$field] = trim(strip_tags($this->input($field)));
            }
        }

        $this->merge($clean);
    }
}
