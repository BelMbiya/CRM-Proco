<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * État intermédiaire « mot de passe correct, code 2FA attendu », porté par la session.
 * L'utilisateur n'est PAS authentifié pendant cette étape : aucune route protégée n'est accessible.
 */
class TwoFactorChallenge
{
    public const SESSION_KEY = 'auth.two_factor.pending';

    public function begin(Request $request, User $user): void
    {
        // Nouvel identifiant de session dès l'étape 1 : une session fixée à l'avance ne sert à rien.
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, [
            'user_id' => $user->getKey(),
            'expires_at' => now()->addSeconds((int) config('crm.two_factor.challenge_ttl_seconds'))->getTimestamp(),
        ]);
    }

    public function pendingUser(Request $request): ?User
    {
        /** @var array{user_id: int, expires_at: int}|null $pending */
        $pending = $request->session()->get(self::SESSION_KEY);

        if ($pending === null) {
            return null;
        }

        if ($pending['expires_at'] < now()->getTimestamp()) {
            $this->clear($request);

            return null;
        }

        $user = User::query()->find($pending['user_id']);

        return ($user !== null && $user->is_active && $user->hasTwoFactorEnabled()) ? $user : null;
    }

    public static function pendingUserId(Request $request): ?int
    {
        if (! $request->hasSession()) {
            return null;
        }

        $id = $request->session()->get(self::SESSION_KEY.'.user_id');

        return is_int($id) ? $id : null;
    }

    public function clear(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }
}
