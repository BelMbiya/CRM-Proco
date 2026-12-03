<?php

namespace App\Domain\Ticket\States;

use App\Domain\Ticket\Exceptions\InvalidTicketTransition;
use App\Domain\Ticket\TicketStatus;
use App\Domain\Ticket\TicketTransition;
use Illuminate\Support\Carbon;

/**
 * Pattern State : chaque statut connaît ses transitions sortantes et leurs gardes.
 *
 * Les classes concrètes déclarent seulement TRANSITIONS (transition => statut d'arrivée).
 * Le comportement commun (application, liste, assignation) vit ici : aucune règle de circuit
 * n'est dispersée dans des `switch` à travers le code (principe ouvert/fermé).
 */
abstract class TicketState
{
    /**
     * Transitions sortantes, dans l'ordre d'affichage.
     *
     * @var array<string, TicketStatus>
     */
    protected const TRANSITIONS = [];

    abstract public function status(): TicketStatus;

    public function isTerminal(): bool
    {
        return static::TRANSITIONS === [];
    }

    /**
     * @return list<TicketTransition> transitions possibles maintenant (gardes comprises)
     */
    public function availableTransitions(?Carbon $resolvedAt): array
    {
        $available = [];

        foreach (array_keys(static::TRANSITIONS) as $value) {
            $transition = TicketTransition::from($value);

            if ($this->guard($transition, $resolvedAt)) {
                $available[] = $transition;
            }
        }

        return $available;
    }

    /**
     * @throws InvalidTicketTransition
     */
    public function apply(TicketTransition $transition, ?Carbon $resolvedAt): TicketStatus
    {
        $target = static::TRANSITIONS[$transition->value] ?? null;

        if ($target === null || ! $this->guard($transition, $resolvedAt)) {
            throw InvalidTicketTransition::from($this->status(), $transition);
        }

        return $target;
    }

    public function canBeAssigned(): bool
    {
        return ! $this->isTerminal();
    }

    /** Statut après une assignation : inchangé, sauf pour un ticket « nouveau ». */
    public function statusAfterAssignment(): TicketStatus
    {
        return $this->status();
    }

    /** Garde spécifique à un état (par défaut : aucune restriction supplémentaire). */
    protected function guard(TicketTransition $transition, ?Carbon $resolvedAt): bool
    {
        return true;
    }
}
