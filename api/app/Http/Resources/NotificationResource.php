<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Notification présentée au destinataire. Le message est composé ICI à partir de données
 * structurées (et non stocké tout fait) : texte homogène, traduisible, jamais de HTML.
 *
 * @property DatabaseNotification $resource
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array{id: string, kind: string, message: string, ticket: array{id: string, reference: string, subject: string}|null, read_at: string|null, created_at: string|null}
     */
    public function toArray(Request $request): array
    {
        /** @var array{kind?: string, ticket?: array{id: string, reference: string, subject: string}, actor?: string|null, metric?: string} $data */
        $data = $this->resource->data;
        $kind = $data['kind'] ?? 'unknown';

        return [
            'id' => (string) $this->resource->id,
            'kind' => (string) $kind,
            'message' => self::message($kind, $data),
            'ticket' => self::ticket($data),
            'read_at' => $this->resource->read_at?->toIso8601String(),
            'created_at' => $this->resource->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array{ticket?: array{id: string, reference: string, subject: string}}  $data
     * @return array{id: string, reference: string, subject: string}|null
     */
    private static function ticket(array $data): ?array
    {
        $ticket = $data['ticket'] ?? null;

        return $ticket === null ? null : [
            'id' => (string) $ticket['id'],
            'reference' => (string) $ticket['reference'],
            'subject' => (string) $ticket['subject'],
        ];
    }

    /**
     * @param  array{ticket?: array{reference: string}, actor?: string|null, metric?: string, internal?: bool}  $data
     */
    private static function message(string $kind, array $data): string
    {
        $reference = $data['ticket']['reference'] ?? '';
        $actor = $data['actor'] ?? 'Quelqu\'un';
        $what = ($data['metric'] ?? '') === 'first_response' ? 'première réponse' : 'résolution';

        return match ($kind) {
            'assigned' => "{$actor} vous a assigné le ticket {$reference}.",
            'commented' => ($data['internal'] ?? false)
                ? "{$actor} a ajouté une note interne sur le ticket {$reference}."
                : "{$actor} a noté un échange client sur le ticket {$reference}.",
            'reopened' => "{$actor} a rouvert le ticket {$reference}.",
            'sla_warning' => "Délai de {$what} bientôt atteint pour le ticket {$reference}.",
            'sla_breach' => "Délai de {$what} dépassé pour le ticket {$reference}.",
            default => 'Nouvelle notification.',
        };
    }
}
