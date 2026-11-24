<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Exports de tickets expirés : fichiers supprimés au-delà de 24 h.
Schedule::command('crm:purge-ticket-exports')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('crm:purge-campaign-exports')->hourly()->withoutOverlapping()->onOneServer();

// Escalade SLA (US-2.2) : alertes d'approche et de dépassement.
Schedule::command('crm:sla-escalate')->everyMinute()->withoutOverlapping()->onOneServer();
