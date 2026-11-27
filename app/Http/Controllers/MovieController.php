<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexMovieRequest;
use App\Http\Requests\StoreMovieRequest;
use App\Http\Requests\UpdateMovieRequest;
use App\Http\Resources\MovieResource;
use App\Models\Movie;
use App\Services\MovieService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class MovieController extends Controller
{
    public function __construct(private readonly MovieService $movies) {}

    public function index(IndexMovieRequest $request): AnonymousResourceCollection
    {
        $filters = $request->safe()->only(['format', 'genre', 'search'])
            + ['only_available' => $request->boolean('only_available')];

        return MovieResource::collection(
            $this->movies->list($filters, $request->integer('per_page', config('marketplace.per_page')))
        );
    }

    public function find(int $movieId): MovieResource
    {
        return new MovieResource($this->movies->find($movieId));
    }

    public function store(StoreMovieRequest $request): JsonResponse
    {
        // El vendedor sale del token, nunca del body
        $movie = $this->movies->create($request->user()->id, $request->validated());

        return (new MovieResource($movie))->response()->setStatusCode(201);
    }

    public function update(UpdateMovieRequest $request, int $movieId): MovieResource
    {
        $movie = Movie::findOrFail($movieId); // 404 automático si no existe

        // Autorización: la MoviePolicy solo deja editar al vendedor dueño (403 si no)
        Gate::authorize('update', $movie);

        return new MovieResource($this->movies->update($movie, $request->validated()));
    }

    public function destroy(int $movieId): JsonResponse
    {
        $movie = Movie::findOrFail($movieId);
        Gate::authorize('delete', $movie);

        $this->movies->delete($movie);

        return response()->json(null, 204); // 204 = éxito sin contenido
    }
}
