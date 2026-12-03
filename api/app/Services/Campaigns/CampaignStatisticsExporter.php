<?php

namespace App\Services\Campaigns;

use App\Domain\Campaign\CallOutcome;
use App\Domain\Reporting\ReportingPeriod;
use App\Queries\Campaigns\CampaignStatistics;
use App\Services\Tickets\TicketExporter;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Classeur Excel des statistiques de campagnes (US-3.11) : synthèse, par campagne, par agent
 * (pilotage), jour par jour. Nombres, taux et durées sont de VRAIES valeurs Excel (triables,
 * additionnables) ; les textes sont neutralisés contre l'injection de formules.
 *
 * Agrégats bornés (366 jours au plus, une ligne par campagne et par agent) : écrit directement
 * dans la réponse, sans file d'attente.
 *
 * @phpstan-import-type Stats from CampaignStatistics
 * @phpstan-import-type Counts from CampaignStatistics
 */
final class CampaignStatisticsExporter
{
    private const DURATION = '[h]:mm:ss';

    private const PERCENT = '0%';

    private const COUNT_HEADERS = ['Appels', 'Joints', 'Aboutis', 'Taux d\'aboutissement', 'Refus', 'Rappels demandés', 'Non joints', 'Durée moyenne', 'Temps total'];

    /**
     * @param  Stats  $stats
     * @param  array<string, string>  $context  filtres et auteur affichés en tête (libellé → valeur)
     */
    public function write(string $target, array $stats, ReportingPeriod $period, array $context, bool $steering): void
    {
        $writer = new Writer;
        $writer->openToFile($target);

        $this->summary($writer, $stats, $period, $context);
        $this->campaigns($writer, $stats, $steering);
        if ($steering) {
            $this->agents($writer, $stats);
        }
        $this->daily($writer, $stats);

        $writer->close();
    }

    /**
     * @param  Stats  $stats
     * @param  array<string, string>  $context
     */
    private function summary(Writer $writer, array $stats, ReportingPeriod $period, array $context): void
    {
        $sheet = $writer->getCurrentSheet()->setName('Synthèse');
        $sheet->setColumnWidth(30, 1);
        $sheet->setColumnWidth(40, 2);
        $sheet->setColumnWidth(12, 3);

        $writer->addRow(Row::fromValuesWithStyle(['Statistiques des campagnes d\'appels'], new Style(fontBold: true, fontSize: 14)));
        $facts = [
            'Période' => sprintf('du %s au %s', $period->from->format('d/m/Y'), $period->to->format('d/m/Y')),
            ...$context,
            'Généré le' => CarbonImmutable::now($period->timezone)->format('d/m/Y H:i'),
        ];
        foreach ($facts as $label => $value) {
            $writer->addRow(Row::fromValues([$label, TicketExporter::safe($value)]));
        }

        $totals = $stats['totals'];
        $writer->addRow(Row::fromValues([]));
        $this->header($writer, ['Indicateur', 'Valeur', 'Part des appels']);
        $this->indicator($writer, 'Appels', $totals['calls']);
        foreach (['Joints' => 'reached', 'Aboutis' => 'completed', 'Refus' => 'refused', 'Rappels demandés' => 'callbacks', 'Non joints' => 'unreached'] as $label => $key) {
            $this->indicator($writer, $label, $totals[$key], self::rate($totals[$key], $totals['calls']));
        }
        $this->indicator($writer, 'Durée moyenne', self::duration($totals['average_duration_seconds']), format: self::DURATION);
        $this->indicator($writer, 'Temps total', self::duration($totals['talk_seconds']), format: self::DURATION);
        $this->indicator($writer, 'Campagnes', $totals['campaigns']);

        $writer->addRow(Row::fromValues([]));
        $this->header($writer, ['Issue', 'Appels', 'Part des appels']);
        foreach (CallOutcome::cases() as $outcome) {
            $count = $stats['outcomes'][$outcome->value] ?? 0;
            $this->indicator($writer, $outcome->label(), $count, self::rate($count, $totals['calls']));
        }
    }

    /**
     * @param  Stats  $stats
     */
    private function campaigns(Writer $writer, array $stats, bool $steering): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent()->setName('Par campagne');
        $sheet->setColumnWidth(44, 1);
        $sheet->setColumnWidthForRange(16, 2, 14);

        $this->header($writer, ['Campagne', 'Statut', ...self::COUNT_HEADERS, ...($steering ? ['Agents', 'Contacts traités', 'Contacts de la liste'] : [])]);
        foreach ($stats['campaigns'] as $row) {
            $this->counts($writer, [TicketExporter::safe($row['name']), $row['status']['label']], $row, $steering
                ? [$row['agents'], $row['contacts']['done'] ?? 0, $row['contacts']['total'] ?? 0]
                : []);
        }
    }

    /**
     * @param  Stats  $stats
     */
    private function agents(Writer $writer, array $stats): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent()->setName('Par agent');
        $sheet->setColumnWidth(32, 1);
        $sheet->setColumnWidth(24, 2);
        $sheet->setColumnWidthForRange(16, 3, 12);

        $this->header($writer, ['Agent', 'Équipe', ...self::COUNT_HEADERS, 'Campagnes']);
        foreach ($stats['agents'] as $row) {
            $this->counts($writer, [TicketExporter::safe($row['name']), TicketExporter::safe($row['team']['name'] ?? 'Sans équipe')], $row, [$row['campaigns']]);
        }
    }

    /**
     * @param  Stats  $stats
     */
    private function daily(Writer $writer, array $stats): void
    {
        $writer->addNewSheetAndMakeItCurrent()->setName('Jour par jour')->setColumnWidthForRange(16, 1, 3);

        $this->header($writer, ['Date', 'Appels', 'Aboutis']);
        foreach ($stats['daily'] as $day) {
            $writer->addRow(Row::fromValues([CarbonImmutable::parse($day['date'])->format('d/m/Y'), $day['calls'], $day['completed']]));
        }
    }

    /**
     * @param  list<string>  $identity
     * @param  Counts  $row
     * @param  list<int>  $extra
     */
    private function counts(Writer $writer, array $identity, array $row, array $extra): void
    {
        $base = count($identity);
        $writer->addRow(Row::fromValuesWithStyles([
            ...$identity,
            $row['calls'], $row['reached'], $row['completed'], self::rate($row['completed'], $row['calls']), $row['refused'],
            $row['callbacks'], $row['unreached'], self::duration($row['average_duration_seconds']), self::duration($row['talk_seconds']),
            ...$extra,
        ], [
            $base + 3 => new Style(format: self::PERCENT),
            $base + 7 => new Style(format: self::DURATION),
            $base + 8 => new Style(format: self::DURATION),
        ]));
    }

    /**
     * @param  non-empty-string|null  $format
     */
    private function indicator(Writer $writer, string $label, int|float $value, float|string $share = '', ?string $format = null): void
    {
        $writer->addRow(Row::fromValuesWithStyles([$label, $value, $share], array_filter([
            1 => $format === null ? null : new Style(format: $format),
            2 => new Style(format: self::PERCENT),
        ])));
    }

    /**
     * @param  list<string>  $headers
     */
    private function header(Writer $writer, array $headers): void
    {
        $writer->addRow(Row::fromValuesWithStyle($headers, new Style(fontBold: true)));
    }

    /** Part (0 à 1) ; cellule vide sans appel, jamais un 0 % trompeur. */
    private static function rate(int $part, int $total): float|string
    {
        return $total === 0 ? '' : $part / $total;
    }

    /** Durée au format Excel (fraction de jour). */
    private static function duration(int $seconds): float
    {
        return $seconds / 86_400;
    }
}
