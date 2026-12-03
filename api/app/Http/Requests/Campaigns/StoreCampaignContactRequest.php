<?php

namespace App\Http\Requests\Campaigns;

use App\Domain\Shared\PhoneNumber;
use App\Models\Campaign;
use App\Rules\PhoneNumberRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Ajouter un numéro à la main dans la liste d'appels.
 */
class StoreCampaignContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage', Campaign::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:30', new PhoneNumberRule],
            'name' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function phone(): PhoneNumber
    {
        return PhoneNumber::parse($this->string('phone')->toString(), (string) config('crm.phone.default_region'));
    }

    public function contactName(): ?string
    {
        $name = trim($this->string('name')->toString());

        return $name === '' ? null : $name;
    }
}
