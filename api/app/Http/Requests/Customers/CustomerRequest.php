<?php

namespace App\Http\Requests\Customers;

use App\Data\Customers\CustomerData;
use App\Domain\Customer\CustomerLanguages;
use App\Domain\Shared\PhoneNumber;
use App\Rules\PhoneNumberRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Socle commun création / modification (Template Method : `presence()` décide si les champs
 * sont obligatoires ou facultatifs).
 */
abstract class CustomerRequest extends FormRequest
{
    private const FIELDS = ['name', 'email', 'notes', 'preferred_language'];

    /** « required » en création, « sometimes » en modification partielle. */
    abstract protected function presence(): string;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $max = (int) config('crm.phone.max_per_customer', 5);

        return [
            'name' => [$this->presence(), 'string', 'min:2', 'max:160'],
            'email' => ['sometimes', 'nullable', 'string', 'email:rfc', 'max:254'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            // Liste blanche : uniquement une langue proposée par l'entreprise. Règle évaluée à la
            // requête (pas Rule::in) : la liste est un paramètre, le contrat OpenAPI reste « string ».
            'preferred_language' => ['sometimes', 'nullable', 'string', 'max:3', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && ! CustomerLanguages::current()->has($value)) {
                    $fail("Cette langue ne fait pas partie des langues de l'entreprise.");
                }
            }],
            'phones' => [$this->presence(), 'array', 'list', 'min:1', 'max:'.$max],
            'phones.*' => ['bail', 'required', 'string', new PhoneNumberRule],
        ];
    }

    /**
     * Doublons détectés APRÈS normalisation : « 081… » et « +243 81… » sont le même numéro.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $phones = $this->input('phones');

                if (! is_array($phones) || $validator->errors()->has('phones*')) {
                    return;
                }

                $seen = [];

                foreach (array_values($phones) as $index => $phone) {
                    $e164 = PhoneNumber::parse((string) $phone, PhoneNumberRule::region())->e164;

                    if (isset($seen[$e164])) {
                        $validator->errors()->add("phones.{$index}", __('validation.distinct', ['attribute' => __('validation.attributes.phone')]));
                    }

                    $seen[$e164] = true;
                }
            },
        ];
    }

    public function toData(): CustomerData
    {
        $validated = $this->validated();

        $attributes = [];

        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $validated)) {
                $value = $validated[$field];
                $attributes[$field] = is_string($value) && trim($value) !== '' ? trim($value) : null;
            }
        }

        $phones = null;

        if (array_key_exists('phones', $validated)) {
            /** @var list<string> $raw */
            $raw = $validated['phones'];
            $phones = array_map(fn (string $phone) => PhoneNumber::parse($phone, PhoneNumberRule::region()), $raw);
        }

        return new CustomerData($attributes, $phones);
    }
}
