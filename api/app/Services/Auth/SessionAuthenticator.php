<?php

namespace App\Services\Auth;

use App\Events\Auth\LoggedOut;
use App\Events\Auth\LoginSucceeded;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;

/**
 * Ouvre et ferme la session HTTP (cookie Sanctum SPA).
 * Régénère l'identifiant de session à chaque changement de niveau de privilège (anti-fixation).
 */
class SessionAuthenticator
{
    public function __construct(private readonly AuthFactory $auth) {}

    /**
     * @param  'password'|'totp'|'recovery_code'  $method
     */
    public function login(Request $request, User $user, string $method = 'password'): void
    {
        $this->guard()->login($user);
        $request->session()->regenerate();

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        LoginSucceeded::dispatch($user, $method);
    }

    public function logout(Request $request): void
    {
        $user = $this->guard()->user();

        $this->guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($user instanceof User) {
            LoggedOut::dispatch($user);
        }
    }

    private function guard(): StatefulGuard
    {
        /** @var StatefulGuard */
        return $this->auth->guard('web');
    }
}
