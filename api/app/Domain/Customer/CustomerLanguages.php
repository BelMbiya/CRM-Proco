<?php

namespace App\Domain\Customer;

use App\Contracts\SettingsRepository;
use App\Enums\Setting;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Langues proposées par l'entreprise (US-3.9) : paramètre de l'instance, jamais codé en dur
 * (Français / Lingala / Swahili chez Proco&Cie, autre liste ailleurs).
 *
 * Un code est en minuscules, 2 ou 3 lettres (ISO 639-1 / 639-3) : même règle que la contrainte
 * CHECK de la base, qui reste le dernier rempart.
 */
final readonly class CustomerLanguages
{
    public const CODE = '/^[a-z]{2,3}$/';

    public const MAX = 20;

    /**
     * @param  list<array{code: string, label: string}>  $languages
     */
    private function __construct(public array $languages) {}

    public static function current(): self
    {
        /** @var list<array{code: string, label: string}> $languages */
        $languages = app(SettingsRepository::class)->get(Setting::CustomerLanguages);

        return new self($languages);
    }

    /** @return list<array{code: string, label: string}> */
    public static function defaults(): array
    {
        return [
            ['code' => 'fr', 'label' => 'Français'],
            ['code' => 'ln', 'label' => 'Lingala'],
            ['code' => 'sw', 'label' => 'Swahili'],
        ];
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_column($this->languages, 'code');
    }

    public function has(string $code): bool
    {
        return in_array($code, $this->codes(), true);
    }

    /** Libellé lisible (le code lui-même si la langue a été retirée de la liste depuis). */
    public function label(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        foreach ($this->languages as $language) {
            if ($language['code'] === $code) {
                return $language['label'];
            }
        }

        return $code;
    }

    /** Règle du paramètre : liste non vide, codes bien formés et uniques, libellés non vides. */
    public static function settingRule(): ValidationRule
    {
        return new class implements ValidationRule
        {
            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                if (! is_array($value) || ! array_is_list($value) || $value === [] || count($value) > CustomerLanguages::MAX) {
                    $fail('Indiquez entre 1 et '.CustomerLanguages::MAX.' langues.');

                    return;
                }

                $seen = [];
                foreach ($value as $language) {
                    $code = is_array($language) ? ($language['code'] ?? null) : null;
                    $label = is_array($language) ? ($language['label'] ?? null) : null;

                    if (! is_string($code) || preg_match(CustomerLanguages::CODE, $code) !== 1) {
                        $fail('Chaque langue a un code de 2 ou 3 lettres minuscules (ex. « fr », « ln »).');

                        return;
                    }
                    if (! is_string($label) || trim($label) === '' || mb_strlen(trim($label)) > 40) {
                        $fail('Chaque langue a un libellé de 1 à 40 caractères.');

                        return;
                    }
                    if (isset($seen[$code])) {
                        $fail("La langue « {$code} » est en double.");

                        return;
                    }
                    $seen[$code] = true;
                }
            }
        };
    }

    /**
     * @return list<array{code: string, label: string}>
     */
    public static function normalize(mixed $value): array
    {
        /** @var list<array{code: string, label: string}> $value */
        return array_map(fn (array $language): array => [
            'code' => $language['code'],
            'label' => trim($language['label']),
        ], $value);
    }
}
