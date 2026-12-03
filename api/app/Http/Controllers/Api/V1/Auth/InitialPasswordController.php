<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SetInitialPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SetInitialPasswordRequest;
use App\Models\User;
use Illuminate\Http\Response;

class InitialPasswordController extends Controller
{
    /**
     * Choisir son mot de passe à la première connexion (remplace le mot de passe temporaire).
     *
     * 409 si le compte n'a pas de mot de passe temporaire. Les autres sessions sont fermées.
     */
    public function __invoke(SetInitialPasswordRequest $request, SetInitialPassword $action): Response
    {
        /** @var User $user */
        $user = $request->user();

        $action->handle($user, $request->string('password')->toString(), $request->session()->getId());

        return response()->noContent();
    }
}
