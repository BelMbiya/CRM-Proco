<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * E-mail d'invitation.
 *
 * - Mis en file (ShouldQueue) : la réponse de l'API n'attend jamais le serveur SMTP.
 * - afterCommit : envoyé seulement si la transaction de création est validée.
 * - Le jeton est placé dans le fragment (#) du lien : il n'est jamais transmis à un serveur
 *   (ni dans les logs d'accès, ni dans l'en-tête Referer).
 */
class UserInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly string $token,
        public readonly Carbon $expiresAt,
        /** Invitation suivie (statut d'envoi) ; null pour un envoi sans suivi. */
        public readonly ?int $invitationId = null,
    ) {
        $this->afterCommit = true;
        $this->onQueue('default');
    }

    /**
     * Échec définitif (toutes les tentatives épuisées) : l'administrateur le voit sur la fiche.
     * Le détail technique (hôte SMTP, message du serveur) reste dans les journaux, jamais dans l'API.
     */
    public function failed(Throwable $exception): void
    {
        // isset() : un job mis en file avant l'ajout du suivi n'a pas cette propriété.
        $invitationId = isset($this->invitationId) ? $this->invitationId : null;

        Log::error('Échec définitif de l\'envoi d\'une invitation.', ['invitation' => $invitationId, 'exception' => $exception]);

        if ($invitationId !== null) {
            UserInvitation::query()->whereKey($invitationId)->update(['mail_status' => 'failed']);
        }
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function acceptUrl(User $user): string
    {
        return config('crm.frontend_url').'/invitation#'.http_build_query([
            'token' => $this->token,
            'email' => $user->email,
        ]);
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Invitation à rejoindre le CRM '.config('app.name'))
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('Un compte a été créé pour vous sur le CRM.')
            ->line('Cliquez sur le bouton ci-dessous pour définir votre mot de passe.')
            ->action('Activer mon compte', $this->acceptUrl($notifiable))
            ->line('Ce lien est personnel et expire le '.$this->expiresAt->timezone(config('app.timezone'))->format('d/m/Y à H:i').'.')
            ->line('Si vous n\'attendiez pas cette invitation, ignorez cet e-mail.');
    }
}
