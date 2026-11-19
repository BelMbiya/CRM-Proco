<?php

namespace App\Http\Requests\Users;

use App\Data\Users\UpdateUserData;
use App\Enums\Role;
use App\Models\User;
use App\Rules\Username;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->target();
        $actor = $this->user();

        if (! $actor instanceof User || ! $actor->can('update', $target)) {
            return false;
        }

        $role = Role::tryFrom((string) $this->input('role'));

        return ! $this->has('role') || $role === null || $actor->can('changeRole', [$target, $role]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Lecture tolérante : la génération OpenAPI évalue ces règles hors contexte de route.
        $target = $this->route('user');
        $id = $target instanceof User ? $target->getKey() : null;

        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'username' => ['sometimes', 'string', new Username, Rule::unique('users', 'username')->ignore($id)],
            'email' => ['sometimes', 'string', 'email:rfc', 'max:254', Rule::unique('users', 'email')->ignore($id)],
            'role' => ['sometimes', 'string', Rule::enum(Role::class)],
        ];
    }

    public function toData(): UpdateUserData
    {
        return new UpdateUserData(
            name: $this->has('name') ? trim($this->string('name')->toString()) : null,
            username: $this->has('username') ? $this->string('username')->toString() : null,
            email: $this->has('email') ? $this->string('email')->toString() : null,
            role: $this->has('role') ? Role::from($this->string('role')->toString()) : null,
        );
    }

    public function target(): User
    {
        /** @var User */
        return $this->route('user');
    }

    protected function prepareForValidation(): void
    {
        foreach (['email', 'username'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => mb_strtolower(trim($this->input($field)))]);
            }
        }
    }
}
