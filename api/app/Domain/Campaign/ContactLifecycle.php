<?php

namespace App\Domain\Campaign;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Devenir d'un contact après un appel (fonction pure, testée unitairement).
 *
 * - Joint : statut final (abouti, refus, hors cible) ou rappel à l'heure convenue.
 * - Non joint (pas de réponse, occupé, messagerie) : relance après le délai de la campagne,
 *   jusqu'au nombre maximal de tentatives, puis « injoignable ».
 * - Faux numéro : sorti de la file.
 */
final class ContactLifecycle
{
    public const MAX_CALLBACK_DAYS = 30;

    /**
     * @param  int  $attemptsSoFar  tentatives effectuées, celle-ci comprise
     */
    public static function after(
        CallOutcome $outcome,
        int $attemptsSoFar,
        int $maxAttempts,
        int $retryDelayMinutes,
        CarbonImmutable $now,
        ?CarbonImmutable $callbackAt = null,
    ): ContactNextStep {
        return match ($outcome) {
            CallOutcome::Completed => new ContactNextStep(ContactStatus::Completed),
            CallOutcome::Refused => new ContactNextStep(ContactStatus::Refused),
            CallOutcome::OutOfTarget => new ContactNextStep(ContactStatus::OutOfTarget),
            CallOutcome::WrongNumber => new ContactNextStep(ContactStatus::Invalid),
            CallOutcome::Callback => new ContactNextStep(ContactStatus::Callback, callbackAt: self::validCallback($callbackAt, $now)),
            CallOutcome::NoAnswer, CallOutcome::Busy, CallOutcome::Voicemail => $attemptsSoFar >= $maxAttempts
                ? new ContactNextStep(ContactStatus::Exhausted)
                : new ContactNextStep(ContactStatus::Pending, nextAttemptAt: $now->addMinutes($retryDelayMinutes)),
        };
    }

    private static function validCallback(?CarbonImmutable $callbackAt, CarbonImmutable $now): CarbonImmutable
    {
        if ($callbackAt === null || $callbackAt->lessThanOrEqualTo($now)) {
            throw new InvalidArgumentException('Le rappel doit être prévu dans le futur.');
        }
        if ($callbackAt->greaterThan($now->addDays(self::MAX_CALLBACK_DAYS))) {
            throw new InvalidArgumentException('Le rappel doit être prévu dans les 30 jours.');
        }

        return $callbackAt;
    }
}
