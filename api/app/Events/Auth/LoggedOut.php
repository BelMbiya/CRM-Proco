<?php

namespace App\Events\Auth;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

final class LoggedOut
{
    use Dispatchable;

    public function __construct(public readonly User $user) {}
}
