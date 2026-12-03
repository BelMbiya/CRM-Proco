<?php

namespace App\Jobs;

use App\Models\CallAttempt;
use App\Services\Campaigns\CalledCustomerRegistrar;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Ajoute aux clients le numéro qui vient d'être appelé (US-3.12) : hors du cycle requête/réponse,
 * après l'enregistrement de l'appel. Rejouable sans effet (idempotent).
 */
class RegisterCalledCustomer implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [5, 30, 120, 600];

    public function __construct(public readonly int $attemptId)
    {
        $this->afterCommit();
    }

    public function handle(CalledCustomerRegistrar $registrar): void
    {
        $attempt = CallAttempt::query()->find($this->attemptId);

        if ($attempt !== null) {
            $registrar->register($attempt);
        }
    }
}
