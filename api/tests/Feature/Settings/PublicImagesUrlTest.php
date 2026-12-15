<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
 * Déploiement « une seule adresse » (sans nom de domaine) : le logo doit être servi à l'adresse de la
 * page, quelle qu'elle soit (localhost sur le poste, IP depuis le réseau). PUBLIC_IMAGES_URL=/images
 * donne des URL relatives ; sans elle, l'URL absolue d'APP_URL est conservée (production).
 */

/** Recharge config/filesystems.php avec PUBLIC_IMAGES_URL (la config est lue au démarrage). */
function publicImagesUrlFor(?string $value): string
{
    $previous = [$_SERVER['PUBLIC_IMAGES_URL'] ?? null, $_ENV['PUBLIC_IMAGES_URL'] ?? null];
    if ($value === null) {
        unset($_SERVER['PUBLIC_IMAGES_URL'], $_ENV['PUBLIC_IMAGES_URL']);
        putenv('PUBLIC_IMAGES_URL');
    } else {
        $_SERVER['PUBLIC_IMAGES_URL'] = $_ENV['PUBLIC_IMAGES_URL'] = $value;
        putenv("PUBLIC_IMAGES_URL={$value}");
    }

    try {
        return (require config_path('filesystems.php'))['disks']['public_images']['url'];
    } finally {
        [$server, $env] = $previous;
        foreach (['_SERVER' => $server, '_ENV' => $env] as $global => $old) {
            if ($old === null) {
                unset($GLOBALS[$global]['PUBLIC_IMAGES_URL']);
            } else {
                $GLOBALS[$global]['PUBLIC_IMAGES_URL'] = $old;
            }
        }
        putenv('PUBLIC_IMAGES_URL');
    }
}

it('utilise PUBLIC_IMAGES_URL quand elle est définie (URL relative, même origine)', function () {
    expect(publicImagesUrlFor('/images/'))->toBe('/images');
});

it('conserve l\'URL absolue d\'APP_URL par défaut (production)', function () {
    expect(publicImagesUrlFor(null))->toBe(rtrim((string) env('APP_URL', 'http://localhost'), '/').'/images');
});

it('expose un logo en URL relative à la page quand l\'URL publique est relative', function () {
    Storage::fake('public_images', ['url' => publicImagesUrlFor('/images')]);
    signedInAdmin();

    $url = $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('logo.png', 240, 80)])
        ->assertOk()
        ->json('data.logo_url');

    expect($url)->toStartWith('/images/branding/logo-')->toEndWith('.png');
    $this->getJson('/v1/branding')->assertJsonPath('data.logo_url', $url);
});
