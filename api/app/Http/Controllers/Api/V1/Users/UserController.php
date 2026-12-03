<?php

namespace App\Http\Controllers\Api\V1\Users;

use App\Actions\Users\CreateUser;
use App\Actions\Users\UpdateUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\IndexUsersRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Resources\User\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class UserController extends Controller
{
    /**
     * Lister les utilisateurs.
     *
     * Filtres : `filter[search]`, `filter[role]`, `filter[status]` (active|inactive|invited).
     * Tri : `sort` parmi name, username, email, created_at, last_login_at (préfixe `-` = décroissant).
     */
    public function index(IndexUsersRequest $request): AnonymousResourceCollection
    {
        $users = $request->toQuery()->build()->paginate($request->perPage())->withQueryString();

        return UserResource::collection($users);
    }

    /**
     * Créer un utilisateur.
     *
     * Le compte reçoit un mot de passe temporaire (`meta.temporary_password`, montré une seule
     * fois, valable 72 h) qu'il devra remplacer à sa première connexion. Aucun e-mail n'est envoyé.
     */
    public function store(StoreUserRequest $request, CreateUser $createUser): JsonResponse
    {
        $data = $request->toData();

        Gate::authorize('assignRole', [User::class, $data->role]);

        /** @var User $actor */
        $actor = $request->user();
        [$user, $temporary] = $createUser->handle($actor, $data);

        return (new UserResource($user->load(['roles', 'pendingInvitation'])))
            ->additional(['meta' => $temporary->toMeta()])
            ->response()
            ->setStatusCode(201)
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Afficher un utilisateur.
     */
    public function show(User $user): UserResource
    {
        Gate::authorize('view', $user);

        return new UserResource($user->load(['roles', 'pendingInvitation']));
    }

    /**
     * Modifier un utilisateur (nom, username, e-mail, rôle).
     */
    public function update(UpdateUserRequest $request, User $user, UpdateUser $updateUser): UserResource
    {
        /** @var User $actor */
        $actor = $request->user();

        return new UserResource($updateUser->handle($actor, $user, $request->toData()));
    }
}
