<?php

namespace App\Http\Controllers\Api\V1\Users;

use App\Actions\Users\IssueTemporaryPassword;
use App\Http\Controllers\Controller;
use App\Http\Resources\User\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserTemporaryPasswordController extends Controller
{
    /**
     * Réinitialiser le mot de passe : émet un mot de passe temporaire (`meta.temporary_password`,
     * montré une seule fois), à changer à la prochaine connexion. Les sessions du compte sont fermées.
     */
    public function __invoke(Request $request, User $user, IssueTemporaryPassword $issue): JsonResponse
    {
        Gate::authorize('resetPassword', $user);

        /** @var User $actor */
        $actor = $request->user();
        $temporary = $issue->handle($actor, $user);

        return (new UserResource($user->fresh(['roles', 'pendingInvitation']) ?? $user))
            ->additional(['meta' => $temporary->toMeta()])
            ->response()
            ->header('Cache-Control', 'no-store, private');
    }
}
