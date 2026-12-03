<?php

namespace App\Services\Pv;

use App\Services\Tickets\TicketExporter;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Classeur d'un PV (US-3.13) : titre, fiche « libellé / valeur », puis sections. Textes neutralisés
 * contre l'injection de formules. Un seul appel ou ticket : écrit directement dans la réponse.
 */
final class PvWorkbook
{
    /**
     * @param  array<string, string|null>  $facts  valeurs vides omises
     * @param  list<array{title: string, rows: list<list<string>>, empty: string}>  $sections
     */
    public static function download(string $filename, string $title, array $facts, array $sections): StreamedResponse
    {
        return response()->streamDownload(
            fn () => self::write($title, $facts, $sections),
            $filename,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }

    /**
     * @param  array<string, string|null>  $facts
     * @param  list<array{title: string, rows: list<list<string>>, empty: string}>  $sections
     */
    private static function write(string $title, array $facts, array $sections): void
    {
        $writer = new Writer;
        $writer->openToFile('php://output');
        $sheet = $writer->getCurrentSheet()->setName('PV');
        $sheet->setColumnWidth(48, 1);
        $sheet->setColumnWidth(70, 2);

        $writer->addRow(Row::fromValuesWithStyle([TicketExporter::safe($title)], new Style(fontBold: true, fontSize: 14)));
        foreach ($facts as $label => $value) {
            if ($value !== null && $value !== '') {
                self::row($writer, [$label, $value]);
            }
        }

        foreach ($sections as $section) {
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValuesWithStyle([$section['title']], new Style(fontBold: true)));
            foreach ($section['rows'] ?: [[$section['empty']]] as $row) {
                self::row($writer, $row);
            }
        }

        $writer->close();
    }

    /**
     * @param  list<string>  $values
     */
    private static function row(Writer $writer, array $values): void
    {
        $writer->addRow(Row::fromValuesWithStyle(array_map(self::cell(...), $values), new Style(shouldWrapText: true)));
    }

    /** Texte neutralisé ; un numéro international (« +243 … ») est inoffensif et reste lisible. */
    private static function cell(string $value): string
    {
        return preg_match('/^\+\d[\d ]*$/', $value) === 1 ? $value : TicketExporter::safe($value);
    }
}
