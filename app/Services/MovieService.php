<?php

namespace App\Services;

use App\Models\Movie;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class MovieService
{
    /**
     * Catálogo paginado con filtros opcionales.
     * Cada filtro solo se aplica si viene en la petición (when).
     *
     * @param  array{format?:string, genre?:string, search?:string, only_available?:bool}  $filters
     */
    public function list(array $filters = [], ?int $perPage = null): LengthAwarePaginator
    {
        $perPage ??= config('marketplace.per_page');

        return Movie::query()
            ->with('seller:id,name,seller_type')
            // Moderación: las películas de vendedores suspendidos no aparecen en el catálogo
            ->whereHas('seller', fn ($q) => $q->whereNull('suspended_at'))
            ->when($filters['format'] ?? null, fn ($q, $v) => $q->ofFormat($v))
            ->when($filters['genre'] ?? null, fn ($q, $v) => $q->where('genre', $v))
            ->when($filters['search'] ?? null, function ($q, $v) {
                // SQL Injection: Eloquent usa consultas preparadas, el texto del usuario
                // nunca se concatena al SQL. Además se escapan % y _ para que no
                // actúen como comodines.
                $escaped = addcslashes($v, '%_\\');
                $q->where('title', 'like', "%{$escaped}%");
            })
            ->when($filters['only_available'] ?? false, fn ($q) => $q->available())
            ->latest()
            ->paginate($perPage); // paginar evita devolver todo el catálogo de golpe
    }

    public function find(int $id): Movie
    {
        return Movie::with('seller:id,name,seller_type')->findOrFail($id);
    }

    public function create(int $sellerId, array $data): Movie
    {
        $movie = new Movie($data);
        // user_id se asigna aquí, desde el token, y NO desde el body:
        // así nadie puede publicar una película a nombre de otro (mass assignment).
        $movie->user_id = $sellerId;
        $movie->save();

        return $movie->load('seller:id,name,seller_type');
    }

    public function update(Movie $movie, array $data): Movie
    {
        $movie->update($data);

        return $movie->refresh()->load('seller:id,name,seller_type');
    }

    public function delete(Movie $movie): void
    {
        // Soft delete: sale del catálogo pero los pedidos que la incluían conservan su historial
        $movie->delete();
    }
}
