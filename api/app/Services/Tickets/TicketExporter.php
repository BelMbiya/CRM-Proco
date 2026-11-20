<?php

namespace App\Services\Tickets;

use App\Contracts\SettingsRepository;
use App\Domain\Ticket\TicketStatus;
use App\Enums\Setting;
use App\Models\Ticket;
use App\Models\TicketExport;
use App\Queries\Tickets\TicketIndexQuery;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Export Excel de la file (US-1.10).
 *
 *  - même Builder que l'écran (TicketIndexQuery) : mêmes filtres, MÊME VISIBILITÉ ;
 *  - lecture par paquets (lazyByIdDesc) et écriture en flux (OpenSpout) : mémoire constante,
 *    quel que soit le volume ;
 *  - colonnes et valeurs en français, dates dans le fuseau de l'entreprise ;
 *  - neutralisation des formules (OWASP « CSV injection ») : une cellule commençant par
 *    = + - @ ou une tabulation est préfixée d'une apostrophe.
 */
class TicketExporter
{
    private const CHUNK = 500;

    private const HEADERS = [
        'Référence', 'Objet', 'Statut', 'Priorité', 'Canal', 'Catégorie', 'Sous-catégorie',
        'Client', 'Téléphone', 'Équipe', 'Assigné à', 'Créé par', 'Créé le',
        'Première réponse', 'Résolu le', 'Clos le', 'Réouvertures',
    ];

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function write(TicketExport $export): void
    {
        $user = $export->user;
        $query = (new TicketIndexQuery($user, $export->filters, $export->sort))->build();
        $timezone = (string) $this->settings->get(Setting::Timezone);

        $temporary = tempnam(sys_get_temp_dir(), 'export').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($temporary);
        $bold = new Style(fontBold: true);
        $writer->addRow(Row::fromValuesWithStyles(self::HEADERS, array_fill(0, count(self::HEADERS), $bold)));

        $count = 0;

        try {
            foreach ($query->reorder()->lazyByIdDesc(self::CHUNK, 'tickets.id', 'id') as $ticket) {
                /** @var Ticket $ticket */
                $writer->addRow(Row::fromValues($this->row($ticket, $timezone)));
                $count++;
            }
        } finally {
            $writer->close();
        }

        $path = sprintf('exports/tickets/%s/%s.xlsx', $user->ulid, $export->ulid);
        $stream = fopen($temporary, 'rb');

        if ($stream === false) {
            throw new \RuntimeException('Fichier d\'export temporaire illisible.');
        }

        try {
            // Copie en flux : le fichier n'est jamais chargé entièrement en mémoire.
            Storage::disk(TicketExport::DISK)->writeStream($path, $stream);
        } finally {
            fclose($stream);
            @unlink($temporary);
        }

        $export->forceFill(['status' => TicketExport::READY, 'row_count' => $count, 'path' => $path])->save();

        $this->audit->record('ticket.exported', actor: $user, metadata: [
            'export' => $export->ulid,
            'rows' => $count,
            'filters' => $export->filters,
        ]);
    }

    /**
     * @return list<string|int>
     */
    private function row(Ticket $ticket, string $timezone): array
    {
        $category = $ticket->category;

        return [
            $ticket->reference,
            self::safe($ticket->subject),
            $ticket->status->label(),
            $ticket->priority->label(),
            $ticket->channel->label(),
            self::safe($category->parent->name ?? $category->name),
            self::safe($category->parent !== null ? $category->name : ''),
            self::safe($ticket->customer->name),
            (string) $ticket->customer->primaryPhone?->phone,
            self::safe($ticket->team->name),
            self::safe($ticket->assignee->name ?? ''),
            self::safe($ticket->creator->name),
            self::date($ticket->created_at, $timezone),
            self::date($ticket->first_response_at, $timezone),
            self::date($ticket->resolved_at, $timezone),
            $ticket->status === TicketStatus::Closed ? self::date($ticket->closed_at, $timezone) : '',
            $ticket->reopened_count,
        ];
    }

    /**
     * Neutralise une valeur qui serait interprétée comme une formule par un tableur.
     */
    public static function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    private static function date(?CarbonInterface $date, string $timezone): string
    {
        return $date === null ? '' : $date->copy()->setTimezone($timezone)->format('d/m/Y H:i');
    }
}
