<?php

namespace App\Http\Requests\Tickets;

use App\Enums\Permission;
use App\Models\Team;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AssignTicketRequest extends TicketActionRequest
{
    protected function ability(): string
    {
        return 'assign';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'assignee_id' => ['required', 'string', 'size:26', Rule::exists(User::class, 'ulid')->where('is_active', true)],
            'team_id' => ['sometimes', 'nullable', 'string', 'size:26', Rule::exists(Team::class, 'ulid')->where('is_active', true)],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * L'assigné doit appartenir à l'équipe qui recevra le ticket et pouvoir traiter des tickets.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['assignee_id', 'team_id'])) {
                    return;
                }

                $assignee = $this->assignee();
                $teamId = $this->team()->id ?? $this->ticket()->team_id;

                if ($assignee->team_id !== $teamId || ! $assignee->hasPermissionTo(Permission::TicketsTransition->value)) {
                    $validator->errors()->add('assignee_id', __('tickets.assignee_not_in_team'));
                }
            },
        ];
    }

    public function assignee(): User
    {
        return User::query()->where('ulid', $this->string('assignee_id')->toString())->firstOrFail();
    }

    public function team(): ?Team
    {
        return $this->filled('team_id')
            ? Team::query()->where('ulid', $this->string('team_id')->toString())->firstOrFail()
            : null;
    }

    public function reason(): ?string
    {
        return $this->optionalText('reason');
    }
}
