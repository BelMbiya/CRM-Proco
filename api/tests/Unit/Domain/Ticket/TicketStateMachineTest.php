<?php

/*
 * Machine à états du ticket (pattern State) — règles pures, sans base de données.
 */

use App\Domain\Ticket\Exceptions\InvalidTicketTransition;
use App\Domain\Ticket\TicketStateFactory;
use App\Domain\Ticket\TicketStatus;
use App\Domain\Ticket\TicketTransition;
use Illuminate\Support\Carbon;

function state(TicketStatus $status)
{
    return TicketStateFactory::for($status);
}

dataset('allowed', [
    'nouveau → annuler' => [TicketStatus::New, TicketTransition::Cancel, TicketStatus::Cancelled],
    'assigné → démarrer' => [TicketStatus::Assigned, TicketTransition::Start, TicketStatus::InProgress],
    'assigné → annuler' => [TicketStatus::Assigned, TicketTransition::Cancel, TicketStatus::Cancelled],
    'en cours → attente client' => [TicketStatus::InProgress, TicketTransition::WaitForCustomer, TicketStatus::WaitingCustomer],
    'en cours → attente tiers' => [TicketStatus::InProgress, TicketTransition::WaitForThirdParty, TicketStatus::WaitingThirdParty],
    'en cours → résoudre' => [TicketStatus::InProgress, TicketTransition::Resolve, TicketStatus::Resolved],
    'attente client → reprendre' => [TicketStatus::WaitingCustomer, TicketTransition::Resume, TicketStatus::InProgress],
    'attente tiers → reprendre' => [TicketStatus::WaitingThirdParty, TicketTransition::Resume, TicketStatus::InProgress],
    'résolu → clore' => [TicketStatus::Resolved, TicketTransition::Close, TicketStatus::Closed],
    'résolu → rouvrir' => [TicketStatus::Resolved, TicketTransition::Reopen, TicketStatus::InProgress],
]);

it('autorise la transition et indique l\'état d\'arrivée', function (TicketStatus $from, TicketTransition $transition, TicketStatus $to) {
    expect(state($from)->apply($transition, resolvedAt: now()))->toBe($to);
})->with('allowed');

it('🛡️ refuse toute transition non prévue par le circuit', function (TicketStatus $from, TicketTransition $transition) {
    state($from)->apply($transition, resolvedAt: now());
})->with([
    'nouveau → résoudre' => [TicketStatus::New, TicketTransition::Resolve],
    'nouveau → démarrer (non assigné)' => [TicketStatus::New, TicketTransition::Start],
    'assigné → résoudre' => [TicketStatus::Assigned, TicketTransition::Resolve],
    'en cours → clore' => [TicketStatus::InProgress, TicketTransition::Close],
    'en cours → annuler (déjà traité)' => [TicketStatus::InProgress, TicketTransition::Cancel],
    'attente client → résoudre' => [TicketStatus::WaitingCustomer, TicketTransition::Resolve],
    'résolu → annuler' => [TicketStatus::Resolved, TicketTransition::Cancel],
])->throws(InvalidTicketTransition::class);

it('🛡️ ne permet plus rien sur un ticket clos ou annulé', function (TicketStatus $terminal) {
    expect(state($terminal)->isTerminal())->toBeTrue()
        ->and(state($terminal)->availableTransitions(now()))->toBe([])
        ->and(state($terminal)->canBeAssigned())->toBeFalse();

    foreach (TicketTransition::cases() as $transition) {
        expect(fn () => state($terminal)->apply($transition, resolvedAt: now()))->toThrow(InvalidTicketTransition::class);
    }
})->with([TicketStatus::Closed, TicketStatus::Cancelled]);

it('liste les transitions disponibles pour chaque état', function (TicketStatus $status, array $expected) {
    expect(state($status)->availableTransitions(now()))->toBe($expected);
})->with([
    'nouveau' => [TicketStatus::New, [TicketTransition::Cancel]],
    'assigné' => [TicketStatus::Assigned, [TicketTransition::Start, TicketTransition::Cancel]],
    'en cours' => [TicketStatus::InProgress, [TicketTransition::WaitForCustomer, TicketTransition::WaitForThirdParty, TicketTransition::Resolve]],
    'attente client' => [TicketStatus::WaitingCustomer, [TicketTransition::Resume]],
    'résolu' => [TicketStatus::Resolved, [TicketTransition::Close, TicketTransition::Reopen]],
]);

it('autorise l\'assignation dans tout état non terminal', function (TicketStatus $status) {
    expect(state($status)->canBeAssigned())->toBeTrue();
})->with([TicketStatus::New, TicketStatus::Assigned, TicketStatus::InProgress, TicketStatus::WaitingCustomer, TicketStatus::Resolved]);

it('fait passer un ticket nouveau à « assigné » lors de sa première assignation, sans changer les autres états', function () {
    expect(state(TicketStatus::New)->statusAfterAssignment())->toBe(TicketStatus::Assigned)
        ->and(state(TicketStatus::InProgress)->statusAfterAssignment())->toBe(TicketStatus::InProgress)
        ->and(state(TicketStatus::Assigned)->statusAfterAssignment())->toBe(TicketStatus::Assigned);
});

describe('fenêtre de réouverture (7 jours)', function () {
    it('autorise la réouverture dans les 7 jours suivant la résolution', function () {
        Carbon::setTestNow('2026-11-19 10:00:00');

        expect(state(TicketStatus::Resolved)->apply(TicketTransition::Reopen, resolvedAt: now()->subDays(6)))
            ->toBe(TicketStatus::InProgress);
    });

    it('🛡️ refuse la réouverture au-delà de 7 jours (créer un nouveau ticket lié)', function () {
        Carbon::setTestNow('2026-11-19 10:00:00');

        expect(state(TicketStatus::Resolved)->availableTransitions(now()->subDays(8)))->toBe([TicketTransition::Close]);

        state(TicketStatus::Resolved)->apply(TicketTransition::Reopen, resolvedAt: now()->subDays(8));
    })->throws(InvalidTicketTransition::class);
});

it('indique quelles transitions exigent un motif ou une note de résolution', function () {
    expect(TicketTransition::Cancel->requiresReason())->toBeTrue()
        ->and(TicketTransition::WaitForCustomer->requiresReason())->toBeTrue()
        ->and(TicketTransition::WaitForThirdParty->requiresReason())->toBeTrue()
        ->and(TicketTransition::Reopen->requiresReason())->toBeTrue()
        ->and(TicketTransition::Resolve->requiresReason())->toBeTrue()
        ->and(TicketTransition::Start->requiresReason())->toBeFalse()
        ->and(TicketTransition::Resume->requiresReason())->toBeFalse()
        ->and(TicketTransition::Close->requiresReason())->toBeFalse();
});

it('couvre chaque statut par une classe d\'état', function () {
    foreach (TicketStatus::cases() as $status) {
        expect(state($status)->status())->toBe($status);
    }
});
