<?php

namespace App\Notifications\Backups;

use App\Models\User;
use Spatie\Backup\Notifications\Notifiable;

/**
 * Destinataires des alertes de sauvegarde : les super-administrateurs actifs, lus à l'envoi
 * (aucune adresse figée dans la configuration).
 */
class SuperAdminBackupNotifiable extends Notifiable
{
    /**
     * @return list<string>
     */
    public function routeNotificationForMail(): array
    {
        $emails = [];

        foreach (User::role('super-admin')->where('is_active', true)->orderBy('id')->pluck('email') as $email) {
            if (is_string($email) && $email !== '') {
                $emails[] = $email;
            }
        }

        return $emails;
    }
}
