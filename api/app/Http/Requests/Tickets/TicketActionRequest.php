<?php

namespace App\Http\Requests\Tickets;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Socle des actions sur un ticket existant : autorisation par la Policy (404 hors périmètre,
 * 403 sans droit) et `version` obligatoire (verrouillage optimiste).
 */
abstract class TicketActionRequest extends FormRequest
{
    /** Capacité de TicketPolicy contrôlée par la requête. */
    abstract protected function ability(): string;

    public function authorize(): Response
    {
        return Gate::inspect($this->ability(), $this->ticket());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['version' => ['required', 'integer', 'min:1']];
    }

    public function ticket(): Ticket
    {
        /** @var Ticket */
        return $this->route('ticket');
    }

    public function actor(): User
    {
        /** @var User */
        return $this->user();
    }

    public function expectedVersion(): int
    {
        return $this->integer('version');
    }

    protected function optionalText(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
