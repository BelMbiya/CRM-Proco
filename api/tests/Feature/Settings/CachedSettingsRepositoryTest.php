<?php

/*
 * Cache des paramètres : un paramètre ajouté par une nouvelle version (ex. sla_targets en phase 2)
 * ne doit jamais manquer parce qu'un cache permanent date d'avant son ajout.
 */

use App\Contracts\SettingsRepository;
use App\Enums\Setting;
use App\Infrastructure\Settings\CachedSettingsRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('se reconstruit si le cache date d\'avant l\'ajout d\'un paramètre', function () {
    // Cache écrit par une version antérieure : sans les paramètres SLA.
    Cache::forever(CachedSettingsRepository::CACHE_KEY, [
        'company_name' => 'Proco&Cie',
        'primary_color' => '#1d4ed8',
        'timezone' => 'Africa/Kinshasa',
    ]);

    $settings = app(SettingsRepository::class);

    expect($settings->get(Setting::SlaTargets))->toBe(Setting::SlaTargets->default())
        ->and(array_keys($settings->all()))->toEqualCanonicalizing(array_map(fn (Setting $s) => $s->value, Setting::cases()));

    // Le cache réparé est complet : plus de reconstruction aux lectures suivantes.
    expect(Cache::get(CachedSettingsRepository::CACHE_KEY))->toHaveKey(Setting::SlaTargets->value);
});

it('l\'écran des paramètres reçoit toujours les délais SLA, même avec un ancien cache', function () {
    Cache::forever(CachedSettingsRepository::CACHE_KEY, ['company_name' => 'Proco&Cie']);
    signedInAdmin();

    $this->getJson('/v1/settings')
        ->assertOk()
        ->assertJsonStructure(['data' => ['business_hours', 'holidays', 'sla_targets' => ['low', 'normal', 'high', 'critical']]]);
});

it('🛡️ un cache corrompu (valeur non tableau) est ignoré', function () {
    Cache::forever(CachedSettingsRepository::CACHE_KEY, 'corrompu');

    expect(app(SettingsRepository::class)->get(Setting::Timezone))->toBeString();
});

it('lit le cache complet sans requête SQL', function () {
    $settings = app(SettingsRepository::class);
    $settings->all(); // amorçage

    DB::enableQueryLog();
    $settings->all();
    $settings->get(Setting::Timezone);

    expect(DB::getQueryLog())->toBe([]);
});
