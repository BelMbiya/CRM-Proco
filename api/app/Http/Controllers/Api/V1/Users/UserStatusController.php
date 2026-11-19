<?php

namespace App\Http\Controllers\Api\V1\Users;

use App\Actions\Users\SetUserActiveState;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class UserStatusController extends Controller
{
    public function __construct(private readonly SetUserActiveState $setActiveState) {}

    /**
     * Désactiver un compte.
     *
     * Ses sessions sont révoquées immédiatement. Interdit sur soi-même et sur un rang supérieur.
     */
    public function deactivate(Request $request, User $user): Response
    {
        Gate::authorize('deactivate', $user);

        $this->setActiveState->handle($this->actor($request), $user, false);

        return response()->noContent();
    }

    /**
     * Réactiver un compte.
     */
    public function activate(Request $request, User $user): Response
    {
        Gate::authorize('activate', $user);

        $this->setActiveState->handle($this->actor($request), $user, true);

        return response()->noContent();
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
