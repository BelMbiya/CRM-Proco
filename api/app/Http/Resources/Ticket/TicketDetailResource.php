<?php

namespace App\Http\Resources\Ticket;

use App\Domain\Ticket\TicketTransition;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Fiche complète d'un ticket : le résumé + la description + ce que l'utilisateur courant
 * peut faire (pilotage par le serveur : l'interface n'affiche que ce que l'API acceptera).
 *
 * @mixin Ticket
 */
class TicketDetailResource extends TicketResource
{
    private int $status = 200;

    private bool $replayed = false;

    /**
     * Réponse de création : 201, ou 200 + `Idempotent-Replayed` pour un renvoi idempotent.
     */
    public function created(bool $replayed): static
    {
        $this->status = $replayed ? 200 : 201;
        $this->replayed = $replayed;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'description' => $this->description,
            'allowed_transitions' => AllowedTransitionResource::collection($this->allowedTransitions($request)),
            'abilities' => [
                'assign' => $this->can($request, 'assign'),
                'claim' => $this->assignee_id === null && $this->state()->canBeAssigned() && $this->can($request, 'claim'),
                'comment' => $this->can($request, 'comment'),
            ],
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->setStatusCode($this->status);

        if ($this->replayed) {
            $response->headers->set('Idempotent-Replayed', 'true');
        }
    }

    /**
     * @return list<TicketTransition>
     */
    private function allowedTransitions(Request $request): array
    {
        return $this->can($request, 'transition') ? $this->state()->availableTransitions($this->resolved_at) : [];
    }

    private function can(Request $request, string $ability): bool
    {
        return $request->user()?->can($ability, $this->resource) ?? false;
    }
}
