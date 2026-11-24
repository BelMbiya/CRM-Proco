<?php

namespace App\Services\Campaigns;

use App\Contracts\SettingsRepository;
use App\Domain\Shared\PhoneNumber;
use App\Enums\Setting;
use App\Models\CallAttempt;
use App\Models\CampaignExport;
use App\Queries\Campaigns\CampaignCallsQuery;
use App\Services\Audit\AuditLogger;
use App\Services\Tickets\TicketExporter;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Export Excel des résultats d'une campagne (US-3.7), au format du fichier tenu jusqu'ici :
 * une ligne par appel, colonnes techniques puis UNE COLONNE PAR QUESTION (réponses en clair).
 *
 * En plus de l'ancien fichier : agent et durée certifiés, issue (y compris non-réponses), rappel,
 * ticket lié. Écriture en flux (mémoire constante), valeurs neutralisées contre l'injection de
 * formules, exécution en file d'attente (connexion longue).
 */
class CampaignExporter
{
    private const CHUNK = 500;

    private const FIXED_HEADERS = ['N°', 'Début', 'Fin', 'Durée', 'Agent', 'Client', 'Téléphone', 'Issue', 'Rappel prévu', 'Ticket', 'Notes'];

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function write(CampaignExport $export): void
    {
        $campaign = $export->campaign()->with('questionnaireVersion')->firstOrFail();
        $timezone = (string) $this->settings->get(Setting::Timezone);
        $questions = $campaign->questionnaireVersion?->definitionData()['questions'] ?? [];

        $temporary = tempnam(sys_get_temp_dir(), 'campaign').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($temporary);

        $headers = [...self::FIXED_HEADERS, ...array_map(fn (array $q) => TicketExporter::safe($q['label']), $questions)];
        $writer->addRow(Row::fromValuesWithStyles($headers, array_fill(0, count($headers), new Style(fontBold: true))));

        $query = (new CampaignCallsQuery($campaign, $export->filters, $timezone))->build()
            ->with(['agent:id,name', 'contact.customer:id,name', 'ticket:id,reference', 'answers']);

        $count = 0;
        try {
            foreach ($query->lazyById(self::CHUNK) as $attempt) {
                /** @var CallAttempt $attempt */
                $writer->addRow(Row::fromValues($this->row(++$count, $attempt, $questions, $timezone)));
            }
        } finally {
            $writer->close();
        }

        $path = "campaign-exports/{$export->ulid}.xlsx";
        Storage::disk(CampaignExport::DISK)->put($path, (string) file_get_contents($temporary));
        @unlink($temporary);

        $export->forceFill(['status' => CampaignExport::READY, 'row_count' => $count, 'path' => $path])->save();
        $this->audit->record('campaign.results-exported', target: $campaign, metadata: ['export' => $export->ulid, 'rows' => $count, 'filters' => $export->filters], actor: $export->user);
    }

    /**
     * @param  list<array{key: string, label: string, options: list<array{key: string, label: string}>}>  $questions
     * @return list<string|int>
     */
    private function row(int $number, CallAttempt $attempt, array $questions, string $timezone): array
    {
        $answers = $attempt->answerMap();
        $contact = $attempt->contact;

        $cells = [
            $number,
            self::date($attempt->started_at, $timezone),
            self::date($attempt->ended_at, $timezone),
            sprintf('%d:%02d', intdiv($attempt->duration_seconds, 60), $attempt->duration_seconds % 60),
            TicketExporter::safe($attempt->agent->name),
            TicketExporter::safe($contact->customer->name ?? $contact->name ?? ''),
            PhoneNumber::fromE164($contact->phone)->international(),
            $attempt->outcome->label(),
            self::date($attempt->callback_at, $timezone),
            $attempt->ticket->reference ?? '',
            TicketExporter::safe($attempt->notes ?? ''),
        ];

        foreach ($questions as $question) {
            $cells[] = TicketExporter::safe($this->answerText($question, $answers[$question['key']] ?? null));
        }

        return $cells;
    }

    /**
     * Réponse en clair : libellés des choix (et non leurs clés), nombres et textes tels quels.
     *
     * @param  array{options: list<array{key: string, label: string}>}  $question
     */
    private function answerText(array $question, mixed $value): string
    {
        $labels = array_column($question['options'], 'label', 'key');

        return match (true) {
            $value === null => '',
            is_array($value) => implode(' ; ', array_map(fn ($key) => $labels[$key] ?? (string) $key, $value)),
            is_string($value) && isset($labels[$value]) => $labels[$value],
            is_scalar($value) => (string) $value,
            default => '',
        };
    }

    private static function date(?CarbonInterface $date, string $timezone): string
    {
        return $date === null ? '' : $date->copy()->setTimezone($timezone)->format('d/m/Y H:i');
    }
}
