<?php

namespace App\Domain\Reporting;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Période de reporting en jours CALENDAIRES de l'entreprise (fuseau paramétré), convertie en
 * bornes UTC demi-ouvertes [début, fin) pour des requêtes indexées. Partagée par le tableau de
 * bord et l'activité des agents : une seule définition de « aujourd'hui » dans l'application.
 */
final class ReportingPeriod
{
    public const MAX_DAYS = 366;

    private function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly string $timezone,
    ) {}

    /**
     * @param  int  $defaultDays  longueur par défaut, se terminant aujourd'hui (1 = aujourd'hui seul)
     *
     * @throws ValidationException période inversée ou plus longue qu'un an
     */
    public static function resolve(?string $from, ?string $to, string $timezone, int $defaultDays): self
    {
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $end = self::parse($to, $timezone) ?? $today;
        $start = self::parse($from, $timezone) ?? $end->subDays($defaultDays - 1);

        if ($start > $end) {
            throw ValidationException::withMessages(['from' => 'La période est invalide (début après la fin).']);
        }
        if ($start->diffInDays($end) > self::MAX_DAYS) {
            throw ValidationException::withMessages(['from' => 'La période ne peut pas dépasser un an.']);
        }

        return new self($start, $end, $timezone);
    }

    /** Début inclus, en UTC. */
    public function start(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->from->format('Y-m-d'), $this->timezone)->startOfDay()->utc();
    }

    /** Fin exclue (lendemain du dernier jour, 00:00 locale), en UTC. */
    public function end(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->to->format('Y-m-d'), $this->timezone)->addDay()->startOfDay()->utc();
    }

    /**
     * @return list<string> chaque jour de la période (AAAA-MM-JJ)
     */
    public function days(): array
    {
        $days = [];
        for ($day = $this->from; $day <= $this->to; $day = $day->addDay()) {
            $days[] = $day->format('Y-m-d');
        }

        return $days;
    }

    /**
     * @return array{from: string, to: string}
     */
    public function toArray(): array
    {
        return ['from' => $this->from->format('Y-m-d'), 'to' => $this->to->format('Y-m-d')];
    }

    private static function parse(?string $date, string $timezone): ?CarbonImmutable
    {
        $parsed = $date === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);

        return $parsed instanceof CarbonImmutable ? $parsed : null;
    }
}
