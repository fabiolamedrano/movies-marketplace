<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\Movie;
use App\Models\User;
use App\Services\AdminService;
use App\Services\MovieService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Moderación. Las rutas ya están protegidas por auth:sanctum + el middleware 'admin'. */
class AdminController extends Controller
{
    public function __construct(
        private readonly AdminService $admin,
        private readonly MovieService $movies,
    ) {}

    public function users(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'search'   => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.config('marketplace.max_per_page')],
        ]);

        return UserResource::collection(
            $this->admin->listUsers($data['search'] ?? null, $data['per_page'] ?? null)
        );
    }

    public function suspend(Request $request, int $userId): UserResource
    {
        return new UserResource(
            $this->admin->suspend(User::findOrFail($userId), $request->user())
        );
    }

    public function restore(int $userId): UserResource
    {
        return new UserResource($this->admin->restore(User::findOrFail($userId)));
    }

    /** Elimina (soft delete) cualquier publicación */
    public function destroyMovie(int $movieId): JsonResponse
    {
        $movie = Movie::findOrFail($movieId);
        Gate::authorize('delete', $movie); // MoviePolicy deja pasar al admin

        $this->movies->delete($movie);

        return response()->json(null, 204);
    }
}
