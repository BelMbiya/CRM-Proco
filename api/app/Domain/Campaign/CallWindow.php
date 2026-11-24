<?php

namespace App\Domain\Campaign;

use App\Models\Campaign;
use Carbon\CarbonImmutable;

/**
 * Fenêtre d'appel d'une campagne (dates + plage horaire, à l'heure LOCALE de l'entreprise).
 *
 * Source unique de vérité : le poste d'appel refuse « Appel suivant » hors fenêtre, et la fiche de
 * la campagne affiche l'état et la prochaine ouverture avec exactement la même règle.
 */
final readonly class CallWindow
{
    public const OPEN = 'open';

    public const NOT_STARTED = 'not_started';

    public const OUTSIDE_HOURS = 'outside_hours';

    public const ENDED = 'ended';

    private function __construct(
        /** @var 'open'|'not_started'|'outside_hours'|'ended' */
        public string $state,
        /** Prochaine ouverture (heure locale), null si ouverte ou terminée. */
        public ?CarbonImmutable $opensAt,
    ) {}

    public static function of(Campaign $campaign, CarbonImmutable $local): self
    {
        $today = $local->format('Y-m-d');
        $time = $local->format('H:i:s');
        $start = substr($campaign->call_window_start, 0, 5);
        $startsOn = $campaign->starts_on?->format('Y-m-d');
        $endsOn = $campaign->ends_on?->format('Y-m-d');

        $openingOn = fn (string $day): CarbonImmutable => CarbonImmutable::parse("{$day} {$start}", $local->getTimezone());

        if ($startsOn !== null && $today < $startsOn) {
            return new self(self::NOT_STARTED, $openingOn($startsOn));
        }
        if ($endsOn !== null && $today > $endsOn) {
            return new self(self::ENDED, null);
        }
        if ($time < $campaign->call_window_start) {
            return new self(self::OUTSIDE_HOURS, $openingOn($today));
        }
        if ($time >= $campaign->call_window_end) {
            $tomorrow = $local->addDay()->format('Y-m-d');

            return $endsOn !== null && $tomorrow > $endsOn
                ? new self(self::ENDED, null)
                : new self(self::OUTSIDE_HOURS, $openingOn($tomorrow));
        }

        return new self(self::OPEN, null);
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }
}
