<?php

namespace App\Infrastructure\Settings;

use App\Contracts\SettingsRepository;
use App\Enums\Setting;
use App\Models\SettingValue;
use App\Models\User;

class EloquentSettingsRepository implements SettingsRepository
{
    public function all(): array
    {
        $stored = SettingValue::query()->pluck('value', 'key');

        $values = [];

        foreach (Setting::cases() as $setting) {
            $values[$setting->value] = $stored->has($setting->value) ? $stored[$setting->value] : $setting->default();
        }

        return $values;
    }

    public function get(Setting $setting): mixed
    {
        return $this->all()[$setting->value];
    }

    public function put(array $values, ?User $actor): void
    {
        $now = now();

        $rows = array_map(fn (string $key, mixed $value) => [
            'key' => $key,
            'value' => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_by' => $actor?->getKey(),
            'updated_at' => $now->format('Y-m-d H:i:sO'),
        ], array_keys($values), $values);

        // Un seul aller-retour : INSERT … ON CONFLICT (key) DO UPDATE.
        SettingValue::query()->upsert($rows, ['key'], ['value', 'updated_by', 'updated_at']);
    }
}
