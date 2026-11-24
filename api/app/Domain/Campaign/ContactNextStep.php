<?php

namespace App\Domain\Campaign;

use Carbon\CarbonImmutable;

/**
 * Résultat de ContactLifecycle::after : nouveau statut et, selon le cas, prochaine tentative ou rappel.
 */
final readonly class ContactNextStep
{
    public function __construct(
        public ContactStatus $status,
        public ?CarbonImmutable $nextAttemptAt = null,
        public ?CarbonImmutable $callbackAt = null,
    ) {}
}
