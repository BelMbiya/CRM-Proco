<?php

namespace App\Actions\Auth;

use App\Data\Auth\LoginCredentials;
use App\Events\Auth\LoginFailed;
use App\Models\User;
use App\Services\Auth\LoginThrottle;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Command : vérifie des identifiants et renvoie l'utilisateur authentifiable.
 * N'ouvre pas la session (responsabilité HTTP, voir SessionAuthenticator).
 */
class AttemptLogin
{
    public const GENERIC_ERROR = 'Identifiants incorrects.';

    public const TEMPORARY_EXPIRED = 'Ce mot de passe temporaire a expiré : demandez-en un nouveau à votre administrateur.';

    /**
     * Hash factice généré avec le même coût que les vrais : un e-mail inconnu coûte autant
     * de calcul qu'un e-mail connu (pas d'énumération des comptes par mesure du temps).
     */
    private static ?string $dummyHash = null;

    public function __construct(
        private readonly LoginThrottle $throttle,
        private readonly Hasher $hasher,
    ) {}

    /**
     * @throws ValidationException identifiants refusés (message générique)
     * @throws ThrottleRequestsException trop de tentatives ou compte verrouillé
     */
    public function handle(LoginCredentials $credentials): User
    {
        // Deux index uniques (email, username) : PostgreSQL combine les deux en BitmapOr, O(log n).
        $user = User::query()
            ->where(fn ($q) => $q->where('email', $credentials->login)->orWhere('username', $credentials->login))
            ->first();

        $this->throttle->ensureNotThrottled($credentials, $user);

        if ($user?->password === null) {
            $this->hasher->check($credentials->password, self::$dummyHash ??= $this->hasher->make(Str::random(40)));
            $this->fail($credentials, LoginFailed::REASON_INVALID_CREDENTIALS, $user);
        }

        if (! $this->hasher->check($credentials->password, $user->password)) {
            $this->fail($credentials, LoginFailed::REASON_INVALID_CREDENTIALS, $user);
        }

        if (! $user->is_active) {
            $this->fail($credentials, LoginFailed::REASON_INACTIVE, $user);
        }

        $this->throttle->clear($credentials, $user);

        // Mot de passe temporaire périmé : identifiants justes, mais il faut en demander un nouveau.
        if ($user->must_change_password && $user->temporary_password_expires_at?->isPast()) {
            throw ValidationException::withMessages(['login' => self::TEMPORARY_EXPIRED]);
        }

        return $user;
    }

    private function fail(LoginCredentials $credentials, string $reason, ?User $user): never
    {
        $this->throttle->recordFailure($credentials, $user);

        LoginFailed::dispatch($credentials->login, $reason, $user);

        throw ValidationException::withMessages(['login' => self::GENERIC_ERROR]);
    }
}
