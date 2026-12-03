<?php

namespace App\Domain\Sla;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Calendrier ouvré (Value Object, calcul pur) : horaires par jour ISO (1 = lundi … 7 = dimanche),
 * jours fériés récurrents (« MM-DD ») ou ponctuels (« AAAA-MM-JJ »), fuseau de l'entreprise.
 *
 * Les instants entrent et sortent en UTC ; les horaires sont interprétés en heure locale, jour
 * par jour (changement d'heure géré par Carbon). Aucune requête, aucune horloge : testable à la minute.
 */
final class BusinessCalendar
{
    /** Garde-fou : au-delà, un délai est considéré comme incalculable (configuration aberrante). */
    private const MAX_DAYS = 3660;

    private const TIME = '/^([01]\d|2[0-3]):([0-5]\d)$/';

    /**
     * @param  array<int, list<array{0: int, 1: int}>>  $hours  jour ISO → plages [début, fin] en minutes depuis minuit
     * @param  array<string, true>  $holidays  ensemble « MM-DD » et « AAAA-MM-JJ »
     */
    private function __construct(
        private readonly array $hours,
        private readonly array $holidays,
        private readonly string $timezone,
    ) {}

    /**
     * @param  array<int|string, mixed>  $hours  ex. ['1' => [['08:00', '17:00']]] (donnée externe : contrôlée ici)
     * @param  list<string>  $holidays
     *
     * @throws InvalidArgumentException configuration incohérente
     */
    public static function fromConfig(array $hours, array $holidays, string $timezone): self
    {
        $parsed = [];
        $total = 0;

        for ($day = 1; $day <= 7; $day++) {
            $ranges = [];

            $dayRanges = $hours[$day] ?? $hours[(string) $day] ?? [];

            foreach (is_array($dayRanges) ? $dayRanges : [] as $range) {
                $range = is_array($range) ? array_values($range) : [];
                [$start, $end] = [self::minutes(self::text($range[0] ?? null)), self::minutes(self::text($range[1] ?? null))];

                if ($end <= $start) {
                    throw new InvalidArgumentException('Une plage horaire doit finir après son début.');
                }

                $ranges[] = [$start, $end];
                $total += $end - $start;
            }

            usort($ranges, fn (array $a, array $b) => $a[0] <=> $b[0]);
            $parsed[$day] = $ranges;
        }

        if ($total === 0) {
            throw new InvalidArgumentException('Le calendrier doit comporter au moins une plage d\'ouverture.');
        }

        return new self($parsed, array_fill_keys($holidays, true), $timezone);
    }

    /**
     * Instant atteint après `$minutes` minutes ouvrées à partir de `$from`.
     */
    public function addBusinessMinutes(CarbonImmutable $from, int $minutes): CarbonImmutable
    {
        $remaining = max(0, $minutes);
        $cursor = $from->setTimezone($this->timezone);

        for ($i = 0; $i < self::MAX_DAYS; $i++) {
            foreach ($this->rangesOn($cursor) as [$start, $end]) {
                $rangeStart = self::wallClock($cursor, $start);
                $rangeEnd = self::wallClock($cursor, $end);

                if ($cursor >= $rangeEnd) {
                    continue;
                }

                $begin = $cursor > $rangeStart ? $cursor : $rangeStart;
                $available = (int) $begin->diffInMinutes($rangeEnd, true);

                if ($remaining <= $available) {
                    return $begin->addMinutes($remaining)->utc();
                }

                $remaining -= $available;
                $cursor = $rangeEnd;
            }

            $cursor = $cursor->addDay()->startOfDay();
        }

        throw new InvalidArgumentException('Délai incalculable avec ce calendrier.');
    }

    /**
     * Minutes ouvrées écoulées entre deux instants (0 si `$to` précède `$from`).
     */
    public function businessMinutesBetween(CarbonImmutable $from, CarbonImmutable $to): int
    {
        if ($to <= $from) {
            return 0;
        }

        $total = 0;
        $cursor = $from->setTimezone($this->timezone);
        $end = $to->setTimezone($this->timezone);

        for ($i = 0; $i < self::MAX_DAYS && $cursor < $end; $i++) {
            foreach ($this->rangesOn($cursor) as [$start, $stop]) {
                $rangeStart = self::wallClock($cursor, $start);
                $rangeEnd = self::wallClock($cursor, $stop);

                $begin = max($cursor, $rangeStart);
                $finish = min($end, $rangeEnd);

                if ($finish > $begin) {
                    $total += (int) $begin->diffInMinutes($finish, true);
                }
            }

            $cursor = $cursor->addDay()->startOfDay();
        }

        return $total;
    }

    /**
     * @return list<array{0: int, 1: int}>
     */
    private function rangesOn(CarbonImmutable $day): array
    {
        if (isset($this->holidays[$day->format('m-d')]) || isset($this->holidays[$day->format('Y-m-d')])) {
            return [];
        }

        return $this->hours[$day->dayOfWeekIso] ?? [];
    }

    /**
     * Heure murale locale du jour (et non « minuit + N minutes ») : correcte les jours de
     * changement d'heure, où une heure de la nuit n'existe pas ou existe deux fois.
     */
    private static function wallClock(CarbonImmutable $day, int $minutes): CarbonImmutable
    {
        return $day->setTime(intdiv($minutes, 60), $minutes % 60);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function minutes(string $time): int
    {
        if (preg_match(self::TIME, $time, $m) !== 1) {
            throw new InvalidArgumentException("Heure invalide : {$time} (format HH:MM attendu).");
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }
}
