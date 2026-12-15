<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

/*
 * withoutOverlapping() pose un verrou (cache Redis) pendant l'exécution. Si le serveur s'arrête en
 * pleine exécution (coupure, redémarrage, « wsl --shutdown »), le verrou n'est jamais libéré : il ne
 * disparaît qu'à son expiration — 24 h par défaut. Pendant ce temps la tâche ne tourne plus du tout
 * (constaté : escalade SLA et métriques figées, « planificateur arrêté » en Supervision).
 * Chaque verrou expire donc peu après la durée normale de sa tâche.
 */

/** @return array<string, Event> */
function scheduledByCommand(): array
{
    $events = [];
    foreach (app(Schedule::class)->events() as $event) {
        // Linux : 'artisan' crm:… ; Windows : "artisan" crm:…
        preg_match('/artisan[\'"]? (\S+)/', (string) $event->command, $match);
        $events[$match[1] ?? (string) $event->command] = $event;
    }

    return $events;
}

it('⚡ les tâches à la minute retrouvent leur verrou en 10 minutes au plus après un arrêt brutal', function (string $command) {
    $event = scheduledByCommand()[$command];

    expect($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBeLessThanOrEqual(10);
})->with(['crm:sla-escalate', 'crm:metrics:flush', 'crm:reap-stalled-work']);

it('⚡ aucun verrou de tâche planifiée ne survit plus de 3 h', function () {
    foreach (scheduledByCommand() as $command => $event) {
        if ($event->withoutOverlapping) {
            expect($event->expiresAt)->toBeLessThanOrEqual(180, "verrou de {$command}");
        }
    }
});
