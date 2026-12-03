<?php

namespace App\Http\Requests\Customers;

use App\Domain\Shared\PhoneNumber;
use App\Models\Customer;
use App\Rules\PhoneNumberRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Recherche par numéro pendant l'appel. En POST : le numéro (donnée personnelle) ne passe
 * jamais dans l'URL, donc jamais dans les journaux d'accès ni l'historique du navigateur.
 */
class LookupCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Customer::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['phone' => ['bail', 'required', 'string', new PhoneNumberRule]];
    }

    public function phone(): PhoneNumber
    {
        return PhoneNumber::parse($this->string('phone')->toString(), PhoneNumberRule::region());
    }
}
