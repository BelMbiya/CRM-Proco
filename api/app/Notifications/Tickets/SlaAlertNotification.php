<?php

namespace App\Notifications\Tickets;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Alerte SLA : approche (80 %) ou dépassement d'une échéance. Dans l'application toujours ;
 * par e-mail si l'utilisateur ne l'a pas désactivé (préférence « sla_email », active par défaut).
 */
class SlaAlertNotification extends TicketNotification
{
    public function __construct(
        Ticket $ticket,
        /** warning | breach */
        public readonly string $kind,
        /** first_response | resolution */
        public readonly string $metric,
    ) {
        parent::__construct($ticket);
    }

    public function kind(): string
    {
        return $this->kind === 'breach' ? 'sla_breach' : 'sla_warning';
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $wantsMail = ! $notifiable instanceof User || $notifiable->prefers('sla_email');

        return $wantsMail ? [...$this->inApp(), 'mail'] : $this->inApp();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $what = $this->metric === 'first_response' ? 'la première réponse' : 'la résolution';
        $subject = $this->kind === 'breach'
            ? "Délai dépassé — {$this->ticket->reference}"
            : "Délai bientôt atteint — {$this->ticket->reference}";

        return (new MailMessage)
            ->subject($subject)
            ->line($this->kind === 'breach'
                ? "Le délai de {$what} du ticket {$this->ticket->reference} est dépassé."
                : "Le délai de {$what} du ticket {$this->ticket->reference} arrive à échéance.")
            ->line('Objet : '.$this->ticket->subject)
            ->action('Ouvrir le ticket', config('crm.frontend_url').'/tickets/'.$this->ticket->ulid);
    }

    protected function extra(): array
    {
        return ['metric' => $this->metric];
    }
}
