<?php

namespace App\Http\Requests\Campaigns;

use App\Domain\Campaign\CallOutcome;
use App\Models\Campaign;
use App\Models\Ticket;
use App\Models\User;
use App\Queries\Tickets\TicketVisibility;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Conclure un appel. Les réponses sont validées plus loin contre la version figée du questionnaire
 * (AnswerValidator) ; l'agent, la durée et le statut sont calculés par le serveur (jamais lus ici).
 */
class RecordCallOutcomeRequest extends FormRequest
{
    private ?Ticket $ticket = null;

    public function authorize(): bool
    {
        $campaign = $this->route('campaign');

        // La politique fixe le statut : 404 hors périmètre (pas d'énumération), 403 sans le droit.
        Gate::authorize('call', $campaign instanceof Campaign ? $campaign : new Campaign);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'outcome' => ['required', 'string', Rule::enum(CallOutcome::class)],
            'answers' => ['present', 'array'],
            'started_at' => ['required', 'date'],
            'callback_at' => ['nullable', 'required_if:outcome,callback', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'ticket_id' => ['nullable', 'string', 'size:26', $this->visibleTicket()],
            'agent_id' => ['prohibited'],
            'duration_seconds' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }

    public function outcome(): CallOutcome
    {
        return CallOutcome::from($this->string('outcome')->toString());
    }

    /**
     * @return array<mixed>
     */
    public function answers(): array
    {
        /** @var array<mixed> */
        return (array) $this->input('answers', []);
    }

    public function startedAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('started_at')->toString());
    }

    public function callbackAt(): ?CarbonImmutable
    {
        return $this->filled('callback_at') ? CarbonImmutable::parse($this->string('callback_at')->toString()) : null;
    }

    public function ticket(): ?Ticket
    {
        return $this->ticket;
    }

    /** 🛡️ Ticket lié : existant ET visible de l'agent (pas de liaison à un ticket d'une autre équipe). */
    private function visibleTicket(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $ticket = is_string($value) ? Ticket::query()->where('ulid', strtolower($value))->first() : null;
            $user = $this->user();

            if ($ticket === null || ! $user instanceof User || ! TicketVisibility::allows($user, $ticket)) {
                $fail('validation.exists')->translate();

                return;
            }

            $this->ticket = $ticket;
        };
    }
}
