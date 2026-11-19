<?php

namespace App\Http\Controllers\Api\V1\Users;

use App\Actions\Users\AcceptInvitation;
use App\Actions\Users\ResendInvitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\AcceptInvitationRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class UserInvitationController extends Controller
{
    /**
     * Renvoyer l'invitation.
     *
     * L'ancien lien devient inutilisable. 409 si le compte est déjà activé.
     */
    public function store(Request $request, User $user, ResendInvitation $resend): Response
    {
        Gate::authorize('resendInvitation', $user);

        /** @var User $actor */
        $actor = $request->user();
        $resend->handle($actor, $user);

        return response()->noContent(202);
    }

    /**
     * Accepter une invitation.
     *
     * Définit le mot de passe. Toute erreur de lien (inconnu, expiré, déjà utilisé) renvoie 403.
     *
     * @unauthenticated
     */
    public function accept(AcceptInvitationRequest $request, AcceptInvitation $accept): Response
    {
        $accept->handle(
            $request->string('email')->toString(),
            $request->string('token')->toString(),
            $request->string('password')->toString(),
        );

        return response()->noContent();
    }
}
