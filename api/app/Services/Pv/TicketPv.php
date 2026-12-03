<?php

namespace App\Services\Pv;

use App\Contracts\SettingsRepository;
use App\Enums\Setting;
use App\Models\Ticket;
use App\Queries\Tickets\TicketTimeline;
use Carbon\CarbonInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PV Excel d'un ticket (US-3.13) : fiche, description et déroulé. 🛡️ Notes internes et alertes de
 * délai exclues, comme dans le PV PDF (il peut être remis au client ou à un tiers).
 */
final class TicketPv
{
    private const TRANSITIONS = [
        'start' => 'a démarré le traitement',
        'wait_for_customer' => 'a mis le ticket en attente du client',
        'wait_for_third_party' => 'a mis le ticket en attente d\'un tiers',
        'resume' => 'a repris le traitement',
        'resolve' => 'a résolu le ticket',
        'reopen' => 'a rouvert le ticket',
        'close' => 'a clos le ticket',
        'cancel' => 'a annulé le ticket',
    ];

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly TicketTimeline $timeline,
    ) {}

    public function download(Ticket $ticket): StreamedResponse
    {
        $category = $ticket->category;
        $customer = $ticket->customer;

        $rows = [];
        foreach ($this->timeline->for($ticket, includeInternal: false) as $event) {
            if ($event['type'] !== 'sla') {
                $rows[] = [(string) $this->date($event['at']), ($event['actor']['name'] ?? 'Système').' '.$this->describe($event['type'], $event['data']).$this->reason($event['type'], $event['data'])];
            }
        }

        return PvWorkbook::download("pv-{$ticket->reference}.xlsx", "Procès-verbal du ticket {$ticket->reference}", [
            'Objet' => $ticket->subject,
            'Client' => $customer->name,
            'Téléphone' => $customer->primaryPhone?->phone,
            'Catégorie' => $category->parent === null ? $category->name : "{$category->parent->name} › {$category->name}",
            'Priorité' => $ticket->priority->label(),
            'Canal' => $ticket->channel->label(),
            'Statut' => $ticket->status->label(),
            'Équipe' => $ticket->team->name,
            'Assigné à' => $ticket->assignee?->name,
            'Créé par' => $ticket->creator->name,
            'Créé le' => $this->date($ticket->created_at),
            'Première réponse' => $this->date($ticket->first_response_at),
            'Résolu le' => $this->date($ticket->resolved_at),
            'Clos le' => $this->date($ticket->closed_at),
            'Description' => $ticket->description,
        ], [['title' => 'Déroulé', 'rows' => $rows, 'empty' => 'Aucun échange enregistré.']]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function describe(string $type, array $data): string
    {
        $text = fn (string $path): string => is_string($value = data_get($data, $path)) ? $value : '';

        return match ($type) {
            'comment' => 'a noté un échange client : '.$text('body'),
            'attachment' => 'a joint un fichier : '.$text('name'),
            'update' => 'a reclassé le ticket',
            'assignment' => 'a assigné le ticket à '.($text('to_assignee.name') ?: 'personne').($text('to_team.name') === '' ? '' : " ({$text('to_team.name')})"),
            default => $text('to.value') !== '' && data_get($data, 'from') === null
                ? 'a créé le ticket'
                : (self::TRANSITIONS[$text('transition.value')] ?? "a passé le statut à « {$text('to.label')} »"),
        };
    }

    /**
     * Motif d'une assignation ou d'un changement de statut (note de résolution pour « Résoudre »).
     *
     * @param  array<string, mixed>  $data
     */
    private function reason(string $type, array $data): string
    {
        $reason = is_string($data['reason'] ?? null) ? trim($data['reason']) : '';
        if ($reason === '' || ! in_array($type, ['status', 'assignment'], true)) {
            return '';
        }

        $label = $type === 'status' && data_get($data, 'transition.value') === 'resolve' ? 'Note de résolution' : 'Motif';

        return " — {$label} : {$reason}";
    }

    private function date(?CarbonInterface $date): ?string
    {
        return $date?->copy()->setTimezone((string) $this->settings->get(Setting::Timezone))->format('d/m/Y H:i');
    }
}
