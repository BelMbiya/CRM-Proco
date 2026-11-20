<?php

namespace App\Http\Requests\Tickets;

use App\Domain\Ticket\TicketTransition;
use Illuminate\Validation\Rule;

class TransitionTicketRequest extends TicketActionRequest
{
    protected function ability(): string
    {
        return 'transition';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $transition = TicketTransition::tryFrom((string) $this->input('transition'));

        return parent::rules() + [
            'transition' => ['required', 'string', Rule::enum(TicketTransition::class)],
            // Motif / note de résolution obligatoire selon la transition (garde du domaine).
            'reason' => [$transition?->requiresReason() ? 'required' : 'nullable', 'string', 'min:3', 'max:2000'],
        ];
    }

    public function transition(): TicketTransition
    {
        return TicketTransition::from($this->string('transition')->toString());
    }

    public function reason(): ?string
    {
        return $this->optionalText('reason');
    }
}
