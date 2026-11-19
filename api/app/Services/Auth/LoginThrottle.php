<?php

namespace App\Services\Auth;

use App\Data\Auth\LoginCredentials;
use App\Models\User;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Exceptions\ThrottleRequestsException;

/**
 * Deux protections complémentaires contre la force brute (OWASP A07) :
 *  1. par couple e-mail + IP : 5 essais / minute (bloque un attaquant ciblé) ;
 *  2. par compte, toutes IP confondues : 20 échecs / heure → verrouillage 15 min
 *     (bloque une attaque distribuée sur un même compte).
 */
class LoginThrottle
{
    private const ACCOUNT_WINDOW_SECONDS = 3600;

    public function __construct(private readonly RateLimiter $limiter) {}

    /**
     * @throws ThrottleRequestsException
     */
    public function ensureNotThrottled(LoginCredentials $credentials, ?User $user): void
    {
        $key = $this->attemptKey($credentials);

        if ($this->limiter->tooManyAttempts($key, $this->maxAttempts())) {
            throw $this->throttled($this->limiter->availableIn($key));
        }

        if ($user?->isLocked()) {
            throw $this->throttled((int) now()->diffInSeconds($user->locked_until, true));
        }
    }

    public function recordFailure(LoginCredentials $credentials, ?User $user): void
    {
        $this->limiter->hit($this->attemptKey($credentials), 60);

        $accountKey = $this->accountKey($credentials, $user);
        $failures = $this->limiter->hit($accountKey, self::ACCOUNT_WINDOW_SECONDS);

        if ($user !== null && $failures >= (int) config('crm.auth.lockout_threshold')) {
            $user->forceFill(['locked_until' => now()->addMinutes((int) config('crm.auth.lockout_minutes'))])->save();
            $this->limiter->clear($accountKey);
        }
    }

    public function clear(LoginCredentials $credentials, User $user): void
    {
        $this->limiter->clear($this->attemptKey($credentials));
        $this->limiter->clear($this->accountKey($credentials, $user));

        if ($user->locked_until !== null) {
            $user->forceFill(['locked_until' => null])->save();
        }
    }

    private function attemptKey(LoginCredentials $credentials): string
    {
        return 'login:'.$credentials->login.'|'.$credentials->ip;
    }

    /**
     * Compteur rattaché au compte (et non à l'identifiant saisi) : alterner e-mail et username
     * ne double pas le nombre d'essais avant verrouillage.
     */
    private function accountKey(LoginCredentials $credentials, ?User $user): string
    {
        return 'login-account:'.($user !== null ? 'user-'.$user->getKey() : $credentials->login);
    }

    private function maxAttempts(): int
    {
        return (int) config('crm.auth.max_attempts_per_minute');
    }

    private function throttled(int $retryAfter): ThrottleRequestsException
    {
        return new ThrottleRequestsException(
            'Trop de tentatives.',
            headers: ['Retry-After' => (string) max(1, $retryAfter)],
        );
    }
}
