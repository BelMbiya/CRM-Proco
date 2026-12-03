<?php

namespace App\Services\Tickets;

use App\Contracts\SettingsRepository;
use App\Domain\Sla\BusinessCalendar;
use App\Domain\Ticket\TicketPriority;
use App\Enums\Setting;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Politique SLA : traduit les paramètres (calendrier ouvré, cibles par priorité) en échéances
 * stockées sur le ticket. Ne sauvegarde rien : l'appelant écrit dans sa propre transaction.
 *
 * Échéance = création + cible + minutes ouvrées suspendues (« attente client ») ;
 * seuil d'alerte = création + 80 % de la cible + suspension.
 */
class SlaPolicy
{
    public const WARNING_RATIO = 0.8;

    private ?BusinessCalendar $calendar = null;

    public function __construct(private readonly SettingsRepository $settings) {}

    public function calendar(): BusinessCalendar
    {
        if ($this->calendar !== null) {
            return $this->calendar;
        }

        $timezone = (string) $this->settings->get(Setting::Timezone);
        /** @var list<string> $holidays */
        $holidays = (array) $this->settings->get(Setting::Holidays);

        try {
            /** @var array<int|string, list<array{0: string, 1: string}>> $hours */
            $hours = (array) $this->settings->get(Setting::BusinessHours);

            return $this->calendar = BusinessCalendar::fromConfig($hours, $holidays, $timezone);
        } catch (InvalidArgumentException) {
            // Configuration invalide en base (validée à l'écriture, donc improbable) : horaires par défaut.
            /** @var array<int|string, list<array{0: string, 1: string}>> $defaults */
            $defaults = Setting::BusinessHours->default();

            return $this->calendar = BusinessCalendar::fromConfig($defaults, $holidays, $timezone);
        }
    }

    /**
     * Calcule (ou recalcule) les échéances et seuils d'un ticket. Les marqueurs d'alerte sont
     * remis à zéro si la nouvelle échéance n'est pas encore atteinte (ex. priorité abaissée).
     */
    public function schedule(Ticket $ticket, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();
        $start = CarbonImmutable::instance($ticket->created_at);
        $targets = $this->targets($ticket->priority);
        $paused = $ticket->sla_paused_minutes;
        $calendar = $this->calendar();

        foreach (['first_response', 'resolution'] as $metric) {
            $target = $targets[$metric];
            $due = $calendar->addBusinessMinutes($start, $target + $paused);
            $warn = $calendar->addBusinessMinutes($start, (int) floor($target * self::WARNING_RATIO) + $paused);

            $ticket->setAttribute("{$metric}_due_at", $due);
            $ticket->setAttribute("{$metric}_warn_at", $warn);

            if ($warn > $now) {
                $ticket->setAttribute("{$metric}_warned_at", null);
            }
            if ($due > $now) {
                $ticket->setAttribute("{$metric}_breached_at", null);
            }
        }
    }

    /** Entrée en « attente client » : l'horloge s'arrête. */
    public function pause(Ticket $ticket, ?CarbonImmutable $now = null): void
    {
        $ticket->sla_paused_at ??= Carbon::instance($now ?? CarbonImmutable::now());
    }

    /** Sortie d'« attente client » : la durée ouvrée suspendue repousse les échéances. */
    public function resume(Ticket $ticket, ?CarbonImmutable $now = null): void
    {
        if ($ticket->sla_paused_at === null) {
            return;
        }

        $now ??= CarbonImmutable::now();
        $ticket->sla_paused_minutes += $this->calendar()->businessMinutesBetween(CarbonImmutable::instance($ticket->sla_paused_at), $now);
        $ticket->sla_paused_at = null;

        $this->schedule($ticket, $now);
    }

    /**
     * @return array{first_response: int, resolution: int}
     */
    public function targets(TicketPriority $priority): array
    {
        /** @var array<string, array{first_response: int, resolution: int}> $all */
        $all = (array) $this->settings->get(Setting::SlaTargets);
        /** @var array<string, array{first_response: int, resolution: int}> $defaults */
        $defaults = Setting::SlaTargets->default();

        return $all[$priority->value] ?? $defaults[$priority->value];
    }
}
