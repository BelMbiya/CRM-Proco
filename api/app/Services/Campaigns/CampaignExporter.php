<?php

namespace App\Services\Campaigns;

use App\Contracts\SettingsRepository;
use App\Domain\Campaign\AnswerText;
use App\Domain\Campaign\ScriptVariables;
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
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\Common\Entity\Sheet;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Export Excel des résultats d'une campagne (US-3.7), à la disposition du fichier de
 * référence (« CAMPAGNE RNPS DETRACTOR(1-49).xlsx ») : une ligne par appel, UNE COLONNE PAR QUESTION
 * (réponses en clair), en-tête bleu filtrable et figé, lignes alternées.
 *
 * En plus de l'ancien fichier : agent et durée certifiés, issue (y compris non-réponses), rappel,
 * ticket lié. Écriture en flux (mémoire constante), valeurs neutralisées contre l'injection de
 * formules, exécution en file d'attente (connexion longue).
 */
class CampaignExporter
{
    private const CHUNK = 500;

    /** Colonnes avant et après les questions, dans l'ordre du fichier de référence. */
    private const BEFORE = ['ID', 'Heure de début', 'Heure de fin', 'Durée', 'NOM DE L\'AGENT', 'Nom du client', 'Numéro de téléphone'];

    private const AFTER = ['Issue', 'Rappel prévu', 'Ticket', 'Notes'];

    private const DATE = 'dd/mm/yyyy hh:mm:ss';

    private const BLUE = '4472C4';

    private const BAND = 'D9E1F2';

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

        $variables = ['campagne.nom' => $campaign->name, 'campagne.periode' => $campaign->period_label, 'commanditaire' => $campaign->sponsor];
        $headers = [
            ...self::BEFORE,
            ...array_map(fn (array $question) => TicketExporter::safe(ScriptVariables::render($question['label'], $variables)), $questions),
            ...self::AFTER,
        ];
        $sheet = $writer->getCurrentSheet()->setName('Appels')->setSheetView(new SheetView(freezeRow: 2));
        $this->widths($sheet, count($questions));
        $writer->addRow(Row::fromValuesWithStyle($headers, new Style(fontBold: true, fontColor: 'FFFFFF', backgroundColor: self::BLUE)));
        $styles = [$this->styles(count($headers), null), $this->styles(count($headers), self::BAND)];

        $query = (new CampaignCallsQuery($campaign, $export->filters, $timezone))->build()
            ->with(['agent:id,name', 'contact.customer:id,name,name_pending', 'ticket:id,reference', 'answers']);

        $count = 0;
        try {
            foreach ($query->lazyById(self::CHUNK) as $attempt) {
                /** @var CallAttempt $attempt */
                $count++;
                $writer->addRow(Row::fromValuesWithStyles($this->row($count, $attempt, $questions, $timezone), $styles[$count % 2]));
            }
            $sheet->setAutoFilter(new AutoFilter(0, 1, count($headers) - 1, $count + 1));
        } finally {
            $writer->close();
        }

        $path = "campaign-exports/{$export->ulid}.xlsx";
        Storage::disk(CampaignExport::DISK)->put($path, (string) file_get_contents($temporary));
        @unlink($temporary);

        $export->forceFill(['status' => CampaignExport::READY, 'row_count' => $count, 'path' => $path])->save();
        $this->audit->record('campaign.results-exported', target: $campaign, metadata: ['export' => $export->ulid, 'rows' => $count, 'filters' => $export->filters], actor: $export->user);
    }

    /** @param  int<0, max>  $questions */
    private function widths(Sheet $sheet, int $questions): void
    {
        $sheet->setColumnWidth(6, 1);
        $sheet->setColumnWidthForRange(20, 2, 3);
        $sheet->setColumnWidth(10, 4);
        $sheet->setColumnWidthForRange(22, 5, 7);
        $first = count(self::BEFORE) + 1;
        if ($questions > 0) {
            $sheet->setColumnWidthForRange(26, $first, $first + $questions - 1);
        }
        $sheet->setColumnWidthForRange(20, $first + $questions, $first + $questions + count(self::AFTER) - 1);
    }

    /**
     * Style de chaque colonne d'une ligne (une ligne sur deux est teintée, comme le fichier de référence).
     *
     * @param  non-empty-string|null  $background
     * @return array<int, Style>
     */
    private function styles(int $columns, ?string $background): array
    {
        $formats = [1 => self::DATE, 2 => self::DATE, 3 => '[h]:mm:ss', $columns - 3 => self::DATE];

        return array_map(
            fn (int $column): Style => new Style(backgroundColor: $background, format: $formats[$column] ?? null),
            range(0, $columns - 1),
        );
    }

    /**
     * @param  list<array{key: string, label: string, type: string, options: list<array{key: string, label: string}>}>  $questions
     * @return list<string|int|float|CarbonInterface|null>
     */
    private function row(int $number, CallAttempt $attempt, array $questions, string $timezone): array
    {
        $answers = $attempt->answerMap();
        $contact = $attempt->contact;

        return [
            $number,
            self::date($attempt->started_at, $timezone),
            self::date($attempt->ended_at, $timezone),
            $attempt->duration_seconds / 86_400,
            TicketExporter::safe($attempt->agent->name),
            TicketExporter::safe($contact->displayName() ?? ''),
            PhoneNumber::fromE164($contact->phone)->international(),
            ...array_map(function (array $question) use ($answers): string|int|float {
                $value = $answers[$question['key']] ?? null;

                // Notes et nombres : vraies valeurs, triables et additionnables.
                return is_int($value) || is_float($value) ? $value : TicketExporter::safe(AnswerText::of($question, $value));
            }, $questions),
            $attempt->outcome->label(),
            self::date($attempt->callback_at, $timezone),
            $attempt->ticket->reference ?? '',
            TicketExporter::safe($attempt->notes ?? ''),
        ];
    }

    private static function date(?CarbonInterface $date, string $timezone): ?CarbonInterface
    {
        return $date?->copy()->setTimezone($timezone);
    }
}
