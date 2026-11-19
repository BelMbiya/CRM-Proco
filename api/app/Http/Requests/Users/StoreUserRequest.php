<?php

namespace App\Http\Requests\Users;

use App\Data\Users\InviteUserData;
use App\Enums\Role;
use App\Models\User;
use App\Rules\Username;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'username' => ['required', 'string', new Username, Rule::unique('users', 'username')],
            'email' => ['required', 'string', 'email:rfc', 'max:254', Rule::unique('users', 'email')],
            'role' => ['required', 'string', Rule::enum(Role::class)],
        ];
    }

    public function toData(): InviteUserData
    {
        return new InviteUserData(
            name: trim($this->string('name')->toString()),
            username: $this->string('username')->toString(),
            email: $this->string('email')->toString(),
            role: Role::from($this->string('role')->toString()),
        );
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
