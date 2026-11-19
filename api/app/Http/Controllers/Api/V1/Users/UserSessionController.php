<?php

namespace App\Http\Controllers\Api\V1\Users;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\SessionRevoker;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class UserSessionController extends Controller
{
    /**
     * Fermer toutes les sessions d'un utilisateur.
     *
     * Ex. poste partagé resté connecté, appareil perdu, suspicion de compromission.
     */
    public function revokeAll(Request $request, User $user, SessionRevoker $revoker, AuditLogger $audit): Response
    {
        Gate::authorize('revokeSessions', $user);

        $count = $revoker->revokeAll($user);

        /** @var User $actor */
        $actor = $request->user();
        $audit->record('user.sessions.revoked', target: $user, metadata: ['count' => $count], actor: $actor);

        return response()->noContent();
    }
}
