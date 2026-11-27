<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Moderación de usuarios. */
class AdminService
{
    public function listUsers(?string $search = null, ?int $perPage = null): LengthAwarePaginator
    {
        return User::query()
            ->when($search, function ($q, $v) {
                $escaped = addcslashes($v, '%_\\');
                $q->where(fn ($w) => $w->where('name', 'like', "%{$escaped}%")
                    ->orWhere('email', 'like', "%{$escaped}%"));
            })
            ->latest()
            ->paginate($perPage ?? config('marketplace.per_page'));
    }

    /**
     * Suspende a un usuario: no podrá iniciar sesión y se le revocan los tokens activos.
     * No se borra el usuario para no romper pedidos ni publicaciones ya existentes.
     */
    public function suspend(User $target, User $actor): User
    {
        if ($target->isAdmin() || $target->is($actor)) {
            throw ValidationException::withMessages([
                'user' => 'No se puede suspender a un administrador.',
            ]);
        }

        DB::transaction(function () use ($target) {
            $target->forceFill(['suspended_at' => now()])->save();
            $target->tokens()->delete();
        });

        return $target->refresh();
    }

    public function restore(User $target): User
    {
        $target->forceFill(['suspended_at' => null])->save();

        return $target->refresh();
    }
}
