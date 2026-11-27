<?php

namespace App\Policies;

use App\Models\Movie;
use App\Models\User;

class MoviePolicy
{
    // Solo el vendedor dueño edita su publicación
    public function update(User $user, Movie $movie): bool
    {
        return $user->id === $movie->user_id;
    }

    // El dueño la elimina; el administrador también (moderación del catálogo)
    public function delete(User $user, Movie $movie): bool
    {
        return $user->id === $movie->user_id || $user->isAdmin();
    }
}
