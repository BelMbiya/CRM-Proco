<?php

/*
 * Canaux temps réel privés (US-2.4) : équipe, global (« voir tout »), personnel. Ensemble, ils
 * couvrent exactement la règle de visibilité des tickets (aucun canal par ticket nécessaire). Autorisation déléguée à App\Broadcasting\TicketChannels,
 * qui applique les mêmes règles que l'API. Point d'authentification : POST /v1/broadcasting/auth
 * (session Sanctum + compte actif).
 */

use App\Broadcasting\TicketChannels;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('users.{ulid}', fn (User $user, string $ulid) => TicketChannels::user($user, $ulid));
Broadcast::channel('teams.{ulid}', fn (User $user, string $ulid) => TicketChannels::team($user, $ulid));
Broadcast::channel('tickets', fn (User $user) => TicketChannels::all($user));
