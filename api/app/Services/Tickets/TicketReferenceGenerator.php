<?php

namespace App\Services\Tickets;

use App\Contracts\SettingsRepository;
use App\Enums\Setting;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Références de tickets lisibles au téléphone : « PRC-2026-000042 ».
 *
 * Concurrence : une seule instruction atomique (upsert + RETURNING) incrémente le compteur
 * de l'année. La ligne du compteur reste verrouillée jusqu'à la fin de la transaction
 * appelante : les créations simultanées sont sérialisées sur ce seul point (quelques µs),
 * chaque transaction obtient une valeur distincte, et une création annulée rend son numéro
 * (rollback) → ni collision, ni trou.
 */
class TicketReferenceGenerator
{
    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * Prochain numéro de l'année. DOIT être appelé dans la transaction qui crée le ticket.
     */
    public function next(int $year): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('La référence doit être attribuée dans la transaction de création du ticket.');
        }

        $row = DB::selectOne(
            'INSERT INTO ticket_sequences (year, last_value) VALUES (?, 1)
             ON CONFLICT (year) DO UPDATE SET last_value = ticket_sequences.last_value + 1
             RETURNING last_value',
            [$year],
        );

        return (int) $row->last_value;
    }

    public function format(int $year, int $number): string
    {
        $prefix = (string) $this->settings->get(Setting::TicketReferencePrefix);

        return sprintf('%s-%d-%06d', $prefix, $year, $number);
    }

    public function allocate(int $year): string
    {
        return $this->format($year, $this->next($year));
    }
}
