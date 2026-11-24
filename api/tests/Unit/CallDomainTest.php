<?php

/*
 * US-3.5 — Règles pures du poste d'appel : devenir d'un contact après un appel, et validation des
 * réponses contre la version figée du questionnaire.
 */

use App\Domain\Campaign\AnswerValidator;
use App\Domain\Campaign\CallOutcome;
use App\Domain\Campaign\ContactLifecycle;
use App\Domain\Campaign\ContactStatus;
use App\Domain\Campaign\QuestionnaireDefinition;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

describe('devenir d\'un contact', function () {
    $now = CarbonImmutable::parse('2026-11-23 10:00:00', 'UTC');

    it('entretien abouti, refus, hors cible, faux numéro : statut final', function (CallOutcome $outcome, ContactStatus $expected) use ($now) {
        $next = ContactLifecycle::after($outcome, attemptsSoFar: 1, maxAttempts: 3, retryDelayMinutes: 120, now: $now);

        expect($next->status)->toBe($expected)->and($next->nextAttemptAt)->toBeNull();
    })->with([
        [CallOutcome::Completed, ContactStatus::Completed],
        [CallOutcome::Refused, ContactStatus::Refused],
        [CallOutcome::OutOfTarget, ContactStatus::OutOfTarget],
        [CallOutcome::WrongNumber, ContactStatus::Invalid],
    ]);

    it('pas de réponse : relance après le délai, tant qu\'il reste des tentatives', function () use ($now) {
        $next = ContactLifecycle::after(CallOutcome::NoAnswer, attemptsSoFar: 1, maxAttempts: 3, retryDelayMinutes: 120, now: $now);

        expect($next->status)->toBe(ContactStatus::Pending)
            ->and($next->nextAttemptAt?->toIso8601String())->toBe('2026-11-23T12:00:00+00:00');
    });

    it('dernière tentative sans succès : contact épuisé', function (CallOutcome $outcome) use ($now) {
        $next = ContactLifecycle::after($outcome, attemptsSoFar: 3, maxAttempts: 3, retryDelayMinutes: 120, now: $now);

        expect($next->status)->toBe(ContactStatus::Exhausted);
    })->with([CallOutcome::NoAnswer, CallOutcome::Busy, CallOutcome::Voicemail]);

    it('rappel demandé : à l\'heure convenue, sans consommer de tentative', function () use ($now) {
        $at = $now->addDay();
        $next = ContactLifecycle::after(CallOutcome::Callback, attemptsSoFar: 3, maxAttempts: 3, retryDelayMinutes: 120, now: $now, callbackAt: $at);

        expect($next->status)->toBe(ContactStatus::Callback)->and($next->callbackAt)->toEqual($at);
    });

    it('🛡️ un rappel sans date, passé ou à plus de 30 jours est refusé', function (?string $at) use ($now) {
        ContactLifecycle::after(CallOutcome::Callback, 1, 3, 120, $now, $at === null ? null : CarbonImmutable::parse($at, 'UTC'));
    })->with([null, '2026-11-23 09:00', '2027-01-30 10:00'])->throws(InvalidArgumentException::class);
});

function callDefinition(): QuestionnaireDefinition
{
    return QuestionnaireDefinition::fromArray([
        'questions' => [
            ['key' => 'consent', 'type' => 'single_choice', 'label' => 'Accord ?', 'required' => true,
                'options' => [['key' => 'yes', 'label' => 'Oui'], ['key' => 'no', 'label' => 'Non', 'action' => 'end_call']]],
            ['key' => 'channels', 'type' => 'multiple_choice', 'label' => 'Canaux', 'required' => false,
                'options' => [['key' => 'sms', 'label' => 'SMS'], ['key' => 'call', 'label' => 'Appel']]],
            ['key' => 'details', 'type' => 'long_text', 'label' => 'Précisez', 'required' => true,
                'visible_if' => ['question' => 'consent', 'equals' => ['yes']]],
            ['key' => 'age', 'type' => 'number', 'label' => 'Âge', 'required' => false, 'min' => 18, 'max' => 99],
            ['key' => 'since', 'type' => 'date', 'label' => 'Depuis', 'required' => false],
            ['key' => 'score', 'type' => 'nps', 'label' => 'Note', 'required' => false],
        ],
    ]);
}

describe('réponses', function () {
    function answerErrors(QuestionnaireDefinition $definition, array $answers, bool $complete = true): array
    {
        try {
            AnswerValidator::validate($definition, $answers, $complete);
        } catch (ValidationException $e) {
            return array_keys($e->errors());
        }

        return [];
    }

    it('accepte un entretien complet et normalise les valeurs', function () {
        $definition = callDefinition();
        $clean = AnswerValidator::validate($definition, [
            'consent' => 'yes', 'channels' => ['sms', 'call'], 'details' => '  Coupures fréquentes ', 'age' => '42', 'since' => '2026-03-01', 'score' => 9,
        ], complete: true);

        expect($clean)->toBe([
            'consent' => 'yes', 'channels' => ['sms', 'call'], 'details' => 'Coupures fréquentes', 'age' => 42, 'since' => '2026-03-01', 'score' => 9,
        ]);
    });

    it('une question masquée par sa condition n\'est ni exigée ni conservée', function () {
        $definition = callDefinition();
        expect(AnswerValidator::validate($definition, ['consent' => 'no', 'details' => 'ignoré'], complete: true))->toBe(['consent' => 'no']);
    });

    it('exige les questions obligatoires visibles seulement pour un entretien abouti', function () {
        $definition = callDefinition();
        expect(answerErrors($definition, ['consent' => 'yes']))->toBe(['answers.details']);
        expect(answerErrors($definition, ['consent' => 'yes'], complete: false))->toBe([]);
    });

    it('🛡️ refuse choix inconnus, types incohérents, bornes, dates et notes invalides, questions inconnues', function () {
        $definition = callDefinition();
        expect(answerErrors($definition, ['consent' => 'maybe']))->toContain('answers.consent');
        expect(answerErrors($definition, ['consent' => 'yes', 'details' => 'x', 'channels' => 'sms']))->toContain('answers.channels');
        expect(answerErrors($definition, ['consent' => 'yes', 'details' => 'x', 'age' => 12]))->toContain('answers.age');
        expect(answerErrors($definition, ['consent' => 'yes', 'details' => 'x', 'since' => '31/02/2026']))->toContain('answers.since');
        expect(answerErrors($definition, ['consent' => 'yes', 'details' => 'x', 'score' => 11]))->toContain('answers.score');
        expect(answerErrors($definition, ['consent' => 'yes', 'details' => 'x', 'password' => 'secret']))->toContain('answers.password');
        expect(answerErrors($definition, ['consent' => 'yes', 'details' => str_repeat('a', 2001)]))->toContain('answers.details');
    });
});
