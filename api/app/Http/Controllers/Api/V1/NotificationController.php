<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Centre de notifications : uniquement les notifications de l'utilisateur connecté.
 * Toute recherche passe par sa relation `notifications()` : celle d'un autre répond 404.
 */
class NotificationController extends Controller
{
    /**
     * Mes notifications, les plus récentes d'abord (curseur). `filter[unread]=1` : non lues seulement.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'filter' => ['sometimes', 'array'],
            'filter.unread' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $notifications = $this->user($request)->notifications()
            ->when($request->boolean('filter.unread'), fn ($query) => $query->whereNull('read_at'))
            ->reorder()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate($request->integer('per_page', 20));

        return NotificationResource::collection($notifications);
    }

    /**
     * Non lus : nombre de notifications (cloche) et tickets concernés (pastille « Tickets »).
     *
     * `tickets` : identifiants distincts, 200 au plus (au-delà, la pastille affiche « 99+ »).
     *
     * @response array{data: array{count: int, tickets: list<string>}}
     */
    public function unreadCount(Request $request): JsonResponse
    {
        $user = $this->user($request);

        /** @var list<string> $tickets */
        $tickets = $user->unreadNotifications()->reorder()->toBase()
            ->selectRaw("distinct (data->'ticket'->>'id') as ticket")
            ->whereRaw("(data->'ticket'->>'id') is not null")
            ->limit(200)
            ->pluck('ticket')
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();

        return response()->json(['data' => [
            'count' => $user->unreadNotifications()->count(),
            'tickets' => $tickets,
        ]]);
    }

    /**
     * Ticket consulté : ses notifications non lues (les miennes uniquement) passent à « lues ».
     *
     * Idempotent, une seule requête UPDATE. 404 hors de mon périmètre.
     */
    public function markTicketSeen(Request $request, Ticket $ticket): Response
    {
        Gate::authorize('view', $ticket);

        $this->user($request)->unreadNotifications()
            ->whereRaw("(data->'ticket'->>'id') = ?", [$ticket->ulid])
            ->update(['read_at' => now()]);

        return response()->noContent();
    }

    /**
     * Marquer une notification comme lue.
     */
    public function markRead(Request $request, string $notification): Response
    {
        $this->user($request)->notifications()->whereKey($notification)->firstOrFail()->markAsRead();

        return response()->noContent();
    }

    /**
     * Tout marquer comme lu (une seule requête).
     */
    public function markAllRead(Request $request): Response
    {
        $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }

    /**
     * Mes préférences de notification.
     *
     * @response array{data: array{sla_email: bool}}
     */
    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate(['sla_email' => ['required', 'boolean']]);
        $user = $this->user($request);

        $user->forceFill(['notification_preferences' => [...($user->notification_preferences ?? []), 'sla_email' => (bool) $validated['sla_email']]])->save();

        return response()->json(['data' => ['sla_email' => $user->prefers('sla_email')]]);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
