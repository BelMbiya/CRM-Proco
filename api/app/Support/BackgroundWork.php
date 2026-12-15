<?php

namespace App\Support;

/**
 * Messages présentés à l'utilisateur quand une demande en arrière-plan n'aboutit pas.
 * Ils disent quoi faire, sans détail technique.
 */
final class BackgroundWork
{
    public const NEVER_STARTED = 'Le traitement en arrière-plan n\'a pas démarré (service de traitement indisponible). '
        .'Relancez la demande ; si le problème persiste, prévenez l\'administrateur.';

    public const INTERRUPTED = 'Le traitement a été interrompu avant la fin. Relancez la demande.';
}
