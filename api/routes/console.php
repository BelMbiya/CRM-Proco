<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Verrous anti-chevauchement : expiration juste au-delà de la durée normale de chaque tâche. Après un
// arrêt brutal (coupure, redémarrage), un verrou jamais libéré bloquerait sinon la tâche 24 h.

// Exports de tickets expirés : fichiers supprimés au-delà de 24 h.
Schedule::command('crm:purge-ticket-exports')->hourly()->withoutOverlapping(30)->onOneServer();
Schedule::command('crm:purge-campaign-exports')->hourly()->withoutOverlapping(30)->onOneServer();

// Escalade SLA (US-2.2) : alertes d'approche et de dépassement.
Schedule::command('crm:sla-escalate')->everyMinute()->withoutOverlapping(5)->onOneServer();

// Exports et imports bloqués (worker absent ou tué) : mis en échec avec un message clair.
Schedule::command('crm:reap-stalled-work')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();

// Supervision (US-4.3) : métriques agrégées par minute + battement du planificateur.
Schedule::command('crm:metrics:flush')->everyMinute()->withoutOverlapping(5)->onOneServer();

// Sauvegardes (US-4.5) : archive chiffrée chaque nuit, rétention, surveillance, restauration d'essai.
// Tâches longues en arrière-plan : elles ne retardent jamais l'escalade SLA ni les métriques.
Schedule::command('crm:backup')->dailyAt('01:30')->withoutOverlapping(180)->onOneServer()->runInBackground();
Schedule::command('backup:clean')->dailyAt('03:00')->withoutOverlapping(60)->onOneServer()->runInBackground();
Schedule::command('backup:monitor')->dailyAt('08:00')->onOneServer();
Schedule::command('crm:backup:verify')->weeklyOn(0, '04:00')->withoutOverlapping(180)->onOneServer()->runInBackground();
