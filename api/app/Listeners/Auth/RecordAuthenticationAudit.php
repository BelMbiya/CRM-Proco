<?php

namespace App\Listeners\Auth;

use App\Events\Auth\LoggedOut;
use App\Events\Auth\LoginFailed;
use App\Events\Auth\LoginSucceeded;
use App\Services\Audit\AuditLogger;

/**
 * Observer : trace les événements d'authentification dans l'audit,
 * sans que le code d'authentification connaisse le journal.
 * Enregistré par la découverte automatique de Laravel (méthodes handle* typées).
 */
class RecordAuthenticationAudit
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handleSucceeded(LoginSucceeded $event): void
    {
        $this->audit->record(
            'auth.login.succeeded',
            target: $event->user,
            metadata: ['method' => $event->method],
            actor: $event->user,
        );
    }

    public function handleFailed(LoginFailed $event): void
    {
        $this->audit->record(
            'auth.login.failed',
            target: $event->user,
            metadata: ['login' => $event->login, 'reason' => $event->reason],
        );
    }

    public function handleLoggedOut(LoggedOut $event): void
    {
        $this->audit->record('auth.logout', target: $event->user, actor: $event->user);
    }
}
