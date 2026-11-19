<?php

namespace App\Events\Auth;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

final class LoginSucceeded
{
    use Dispatchable;

    /**
     * @param  'password'|'totp'|'recovery_code'  $method  dernier facteur ayant ouvert la session
     */
    public function __construct(
        public readonly User $user,
        public readonly string $method = 'password',
    ) {}
}
