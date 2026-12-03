<?php

namespace App\Http\Requests\Administration;

use App\Enums\Permission;
use App\Models\Team;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Création / modification d'une équipe. Le superviseur doit être actif et pouvoir assigner des tickets.
 */
abstract class TeamRequest extends FormRequest
{
    /** Template Method : « required » en création, « sometimes » en modification. */
    abstract protected function presence(): string;

    public function authorize(): bool
    {
        return Gate::allows('manage', Team::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [$this->presence(), 'string', 'min:2', 'max:80', $this->uniqueName()],
            'supervisor_id' => ['sometimes', 'nullable', 'string', 'size:26', $this->eligibleSupervisor()],
        ];
    }

    public function team(): ?Team
    {
        $team = $this->route('team');

        return $team instanceof Team ? $team : null;
    }

    /**
     * @return array{name?: string, supervisor_id?: int|null, is_active?: bool}
     */
    public function changes(): array
    {
        $changes = [];

        if ($this->has('name')) {
            $changes['name'] = trim($this->string('name')->toString());
        }
        if ($this->has('supervisor_id')) {
            $changes['supervisor_id'] = $this->supervisor()?->id;
        }
        if ($this->has('is_active')) {
            $changes['is_active'] = $this->boolean('is_active');
        }

        return $changes;
    }

    private function supervisor(): ?User
    {
        return $this->filled('supervisor_id')
            ? User::query()->where('ulid', strtolower($this->string('supervisor_id')->toString()))->first()
            : null;
    }

    private function uniqueName(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $taken = is_string($value) && Team::query()
                ->whereRaw('lower(name) = lower(?)', [trim($value)])
                ->when($this->team(), fn ($q, Team $team) => $q->whereKeyNot($team->getKey()))
                ->exists();

            if ($taken) {
                $fail('Une équipe porte déjà ce nom.');
            }
        };
    }

    private function eligibleSupervisor(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $user = $this->supervisor();

            if ($user === null || ! $user->is_active) {
                $fail('validation.exists')->translate();
            } elseif (! $user->hasPermissionTo(Permission::TicketsAssign->value)) {
                $fail('Ce compte ne peut pas superviser une équipe (il ne peut pas assigner de tickets).');
            } elseif ($this->user() instanceof User && $user->highestRoleRank() > $this->user()->highestRoleRank()) {
                // 🛡️ Hiérarchie : on ne place pas sous sa gestion un compte de rang supérieur.
                $fail('Vous ne pouvez pas désigner un compte de rang supérieur au vôtre.');
            }
        };
    }
}
