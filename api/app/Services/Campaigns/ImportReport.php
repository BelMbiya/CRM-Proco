<?php

namespace App\Services\Campaigns;

/**
 * Compteurs et erreurs d'un import de liste d'appels, alimentés ligne à ligne.
 */
final class ImportReport
{
    private const MAX_REPORTED_ERRORS = 50;

    public int $totalRows = 0;

    public int $created = 0;

    public int $duplicates = 0;

    public int $invalid = 0;

    /** @var list<array{line: int, reason: string}> 50 premières erreurs (le reste est seulement compté). */
    public array $errors = [];

    public function error(int $line, string $reason): void
    {
        if (count($this->errors) < self::MAX_REPORTED_ERRORS) {
            $this->errors[] = ['line' => $line, 'reason' => $reason];
        }
    }

    /**
     * @return array{total_rows: int, created_count: int, duplicate_count: int, invalid_count: int, errors: list<array{line: int, reason: string}>}
     */
    public function toAttributes(): array
    {
        return [
            'total_rows' => $this->totalRows,
            'created_count' => $this->created,
            'duplicate_count' => $this->duplicates,
            'invalid_count' => $this->invalid,
            'errors' => $this->errors,
        ];
    }
}
