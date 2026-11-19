<?php

namespace App\Events\Auth;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le motif est interne (audit) : il n'est jamais renvoyé au client.
 */
final class LoginFailed
{
    use Dispatchable;

    public const REASON_INVALID_CREDENTIALS = 'invalid_credentials';

    public const REASON_INACTIVE = 'inactive';

    public function __construct(
        public readonly string $login,
        public readonly string $reason,
        public readonly ?User $user = null,
    ) {}
}
