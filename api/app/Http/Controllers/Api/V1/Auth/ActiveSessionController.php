<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\SessionRevoker;
use App\Services\Auth\UserSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ActiveSessionController extends Controller
{
    public function __construct(
        private readonly UserSessions $sessions,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Mes sessions actives.
     *
     * La session courante est signalée et listée en premier.
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->sessions->list($this->user($request), $request->session()->getId()),
        ]);
    }

    /**
     * Fermer une de mes autres sessions.
     *
     * 409 pour la session courante : utiliser `POST /v1/auth/logout`.
     */
    public function destroy(Request $request, string $session): Response
    {
        $user = $this->user($request);
        $rawId = $this->sessions->resolve($user, $session);

        abort_if($rawId === null, 404);
        abort_if(hash_equals($rawId, $request->session()->getId()), 409, 'Pour fermer la session courante, utilisez la déconnexion.');

        $this->sessions->delete($rawId);
        $this->audit->record('auth.session.revoked', target: $user, metadata: ['session' => $session], actor: $user);

        return response()->noContent();
    }

    /**
     * Fermer toutes mes autres sessions (mot de passe requis).
     */
    public function destroyOthers(Request $request, SessionRevoker $revoker): Response
    {
        $request->validate(['password' => ['required', 'string', 'current_password:web']]);

        $user = $this->user($request);
        $count = $revoker->revokeOthers($user, $request->session()->getId());

        $this->audit->record('auth.sessions.revoked_others', target: $user, metadata: ['count' => $count], actor: $user);

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
