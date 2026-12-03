<?php

namespace App\Http\Requests\Tickets;

class StoreTicketCommentRequest extends TicketActionRequest
{
    protected function ability(): string
    {
        return 'comment';
    }

    /**
     * Pas de `version` : un commentaire ne modifie pas l'état du ticket.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:10000'],
            'is_internal' => ['sometimes', 'boolean'],
        ];
    }

    public function body(): string
    {
        return trim($this->string('body')->toString());
    }

    public function internal(): bool
    {
        return $this->boolean('is_internal');
    }
}
