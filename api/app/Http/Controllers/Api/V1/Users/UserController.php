<?php

namespace App\Http\Controllers\Api\V1\Users;

use App\Actions\Users\InviteUser;
use App\Actions\Users\UpdateUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\IndexUsersRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Resources\User\UserResource;
use App\Models\User;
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
     * Inviter un utilisateur.
     *
     * Crée le compte sans mot de passe et envoie un lien d'activation valable 48 h.
     */
    public function store(StoreUserRequest $request, InviteUser $inviteUser): UserResource
    {
        $data = $request->toData();

        Gate::authorize('assignRole', [User::class, $data->role]);

        /** @var User $actor */
        $actor = $request->user();

        return new UserResource($inviteUser->handle($actor, $data)->load(['roles', 'pendingInvitation']));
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
