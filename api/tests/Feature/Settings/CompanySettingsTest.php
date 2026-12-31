<?php

/*
 * US-0.9 — Paramètres entreprise (marque, fuseau, préfixe des tickets) et logo.
 */

use App\Models\AuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    // L'URL publique réelle est conservée (le faux disque utiliserait /storage par défaut).
    Storage::fake('public_images', ['url' => config('filesystems.disks.public_images.url')]);
});

// --- Lecture -------------------------------------------------------------------

it('expose publiquement la marque (page de connexion), sans authentification', function () {
    $this->getJson('/v1/branding')
        ->assertOk()
        ->assertJsonPath('data.company_name', 'CRM')
        ->assertJsonPath('data.primary_color', '#1D4ED8')
        ->assertJsonPath('data.logo_url', null);
});

it('⚡ sert la marque depuis le cache, sans requête SQL', function () {
    $this->getJson('/v1/branding')->assertOk();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->getJson('/v1/branding')->assertOk();

    // Seule écriture tolérée : la métrique HTTP de la requête (sans Redis, US-4.3), après la réponse.
    $queries = array_filter(DB::getQueryLog(), fn (array $query) => ! str_contains($query['query'], 'system_metric_points'));
    expect($queries)->toBe([]);
});

it('liste les paramètres pour les rôles autorisés', function (string $role) {
    $user = userWithRole($role);
    enableTwoFactor($user);
    $this->actingAs($user, 'web');

    $this->getJson('/v1/settings')
        ->assertOk()
        ->assertJsonPath('data.company_name', 'CRM')
        ->assertJsonPath('data.timezone', 'UTC')
        ->assertJsonPath('data.ticket_reference_prefix', 'PRC');
})->with(['admin', 'quality']);

it('🛡️ refuse la lecture des paramètres sans permission', function (string $role) {
    $user = userWithRole($role);
    enableTwoFactor($user);
    $this->actingAs($user, 'web');

    $this->getJson('/v1/settings')->assertForbidden();
})->with(['agent', 'supervisor']);

// --- Modification --------------------------------------------------------------

describe('modification', function () {
    it('met à jour les paramètres, audite avant/après et rafraîchit la marque publique', function () {
        $admin = signedInAdmin();
        $this->getJson('/v1/branding'); // met la marque en cache

        $this->patchJson('/v1/settings', [
            'company_name' => 'Proco & Cie',
            'primary_color' => '#0F766E',
            'timezone' => 'Africa/Kinshasa',
            'ticket_reference_prefix' => 'PCO',
        ])->assertOk()->assertJsonPath('data.company_name', 'Proco & Cie');

        $this->getJson('/v1/branding')
            ->assertJsonPath('data.company_name', 'Proco & Cie')
            ->assertJsonPath('data.primary_color', '#0F766E');

        $log = AuditLog::query()->where('action', 'settings.updated')->sole();
        expect($log->actor_id)->toBe($admin->id)
            ->and($log->changes)->toEqual([
                'before' => ['company_name' => 'CRM', 'primary_color' => '#1D4ED8', 'timezone' => 'UTC', 'ticket_reference_prefix' => 'PRC'],
                'after' => ['company_name' => 'Proco & Cie', 'primary_color' => '#0F766E', 'timezone' => 'Africa/Kinshasa', 'ticket_reference_prefix' => 'PCO'],
            ]);
    });

    it('accepte une modification partielle et normalise la couleur', function () {
        signedInAdmin();

        $this->patchJson('/v1/settings', ['primary_color' => '#0f766e'])
            ->assertOk()
            ->assertJsonPath('data.primary_color', '#0F766E')
            ->assertJsonPath('data.company_name', 'CRM');
    });

    it('n\'audite rien si aucune valeur ne change', function () {
        signedInAdmin();

        $this->patchJson('/v1/settings', ['company_name' => 'CRM'])->assertOk();

        expect(AuditLog::query()->where('action', 'settings.updated')->exists())->toBeFalse();
    });

    it('refuse une couleur illisible avec du texte blanc (contraste < 4,5:1, WCAG AA)', function (string $color) {
        signedInAdmin();

        $this->patchJson('/v1/settings', ['primary_color' => $color])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['primary_color']]);
    })->with(['#FFFF00', '#FFFFFF', '#7DD3FC', '#F59E0B']);

    it('refuse des valeurs invalides', function (array $payload, string $field) {
        signedInAdmin();

        $this->patchJson('/v1/settings', $payload)->assertStatus(422)->assertJsonStructure(['errors' => [$field]]);
    })->with([
        'couleur mal formée' => [['primary_color' => 'blue'], 'primary_color'],
        'couleur courte' => [['primary_color' => '#FFF'], 'primary_color'],
        'fuseau inconnu' => [['timezone' => 'Mars/Olympus'], 'timezone'],
        'préfixe minuscule' => [['ticket_reference_prefix' => 'prc'], 'ticket_reference_prefix'],
        'préfixe trop long' => [['ticket_reference_prefix' => 'PROCOC'], 'ticket_reference_prefix'],
        'nom vide' => [['company_name' => ''], 'company_name'],
    ]);

    it('🛡️ refuse un paramètre inconnu', function () {
        signedInAdmin();

        $this->patchJson('/v1/settings', ['app_debug' => true])->assertStatus(422)->assertJsonStructure(['errors' => ['app_debug']]);
    });

    it('🛡️ réserve la modification aux rôles autorisés', function (string $role) {
        $user = userWithRole($role);
        enableTwoFactor($user);
        $this->actingAs($user, 'web');

        $this->patchJson('/v1/settings', ['company_name' => 'Piraté'])->assertForbidden();
    })->with(['quality', 'supervisor', 'agent']);
});

it('enregistre une couleur d\'accent (halo des boutons), facultative', function () {
    signedInAdmin();
    $this->getJson('/v1/branding')->assertJsonPath('data.accent_color', null);

    $this->patchJson('/v1/settings', ['accent_color' => '#F90F0B'])->assertOk()->assertJsonPath('data.accent_color', '#F90F0B');
    $this->getJson('/v1/branding')->assertJsonPath('data.accent_color', '#F90F0B');
    $this->patchJson('/v1/settings', ['accent_color' => null])->assertOk()->assertJsonPath('data.accent_color', null);
});

it('🛡️ refuse une couleur d\'accent mal formée (injectée dans le style de la page)', function (string $color) {
    signedInAdmin();
    $this->patchJson('/v1/settings', ['accent_color' => $color])->assertStatus(422)->assertJsonValidationErrors('accent_color');
})->with(['red', '#F90F0', 'url(x)', '#F90F0B;color:red']);

// --- Logo ----------------------------------------------------------------------

describe('logo', function () {
    it('enregistre un logo PNG dans public/images/branding et l\'expose', function () {
        signedInAdmin();

        $response = $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('logo.png', 240, 80)])->assertOk();

        $url = $response->json('data.logo_url');
        expect($url)->toContain('/images/branding/logo-')->toEndWith('.png');

        $path = 'branding/'.basename($url);
        Storage::disk('public_images')->assertExists($path);
        $this->getJson('/v1/branding')->assertJsonPath('data.logo_url', $url);
        expect(AuditLog::query()->where('action', 'settings.logo.updated')->exists())->toBeTrue();
    });

    it('accepte le WebP', function () {
        signedInAdmin();

        $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('logo.webp', 120, 60)])->assertOk();
    });

    it('supprime l\'ancien fichier quand le logo est remplacé', function () {
        signedInAdmin();

        $first = basename($this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('a.png')])->json('data.logo_url'));
        $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('b.png')])->assertOk();

        Storage::disk('public_images')->assertMissing("branding/{$first}");
    });

    it('🛡️ assainit un SVG (scripts, gestionnaires d\'événements et liens javascript retirés)', function () {
        signedInAdmin();
        $svg = <<<'SVG'
            <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="100" height="40" onload="alert(1)">
              <script>alert(document.cookie)</script>
              <a xlink:href="javascript:alert(2)"><rect width="100" height="40" fill="#0F766E" onclick="alert(3)"/></a>
            </svg>
            SVG;

        $url = $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->createWithContent('logo.svg', $svg)])
            ->assertOk()->json('data.logo_url');

        $stored = Storage::disk('public_images')->get('branding/'.basename($url));
        expect($stored)->toContain('<rect')
            ->not->toContain('<script')
            ->not->toContain('onload')
            ->not->toContain('onclick')
            ->not->toContain('javascript:');
    });

    it('🛡️ refuse un exécutable renommé en .png (type réel vérifié)', function () {
        signedInAdmin();
        $exe = UploadedFile::fake()->createWithContent('logo.png', "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF".str_repeat("\x00", 64).'This program cannot be run in DOS mode.');

        $this->postJson('/v1/settings/logo', ['logo' => $exe])->assertStatus(422)->assertJsonStructure(['errors' => ['logo']]);
        expect(Storage::disk('public_images')->allFiles())->toBe([]);
    });

    it('🛡️ refuse un script PHP déguisé en image', function () {
        signedInAdmin();
        $php = UploadedFile::fake()->createWithContent('logo.png', '<?php system($_GET["c"]); ?>');

        $this->postJson('/v1/settings/logo', ['logo' => $php])->assertStatus(422);
    });

    it('🛡️ refuse un fichier de plus de 1 Mo', function () {
        signedInAdmin();

        $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('big.png')->size(1025)])->assertStatus(422);
    });

    it('🛡️ refuse les formats non autorisés', function (string $name) {
        signedInAdmin();

        $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image($name)])->assertStatus(422);
    })->with(['logo.gif', 'logo.jpg', 'logo.bmp']);

    it('🛡️ refuse un SVG qui n\'est pas du XML valide', function () {
        signedInAdmin();

        $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg><unclosed')])
            ->assertStatus(422);
    });

    it('retire le logo', function () {
        signedInAdmin();
        $url = $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('a.png')])->json('data.logo_url');

        $this->deleteJson('/v1/settings/logo')->assertNoContent();

        Storage::disk('public_images')->assertMissing('branding/'.basename($url));
        $this->getJson('/v1/branding')->assertJsonPath('data.logo_url', null);
    });

    it('gère un logo pour le thème sombre, indépendant du logo clair', function () {
        signedInAdmin();
        $light = $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('clair.png')])->json('data.logo_url');
        $dark = $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('sombre.png'), 'variant' => 'dark'])
            ->assertOk()->json('data.logo_url');

        expect($dark)->toContain('/images/branding/logo-dark-')->not->toBe($light);
        $this->getJson('/v1/branding')->assertJsonPath('data.logo_url', $light)->assertJsonPath('data.logo_dark_url', $dark);
        $this->getJson('/v1/settings')->assertJsonPath('data.logo_dark_url', $dark);

        $this->deleteJson('/v1/settings/logo?variant=dark')->assertNoContent();
        $this->getJson('/v1/branding')->assertJsonPath('data.logo_url', $light)->assertJsonPath('data.logo_dark_url', null);
        Storage::disk('public_images')->assertMissing(str_replace(Storage::disk('public_images')->url(''), '', $dark));
        expect(AuditLog::query()->where('action', 'settings.logo.removed')->sole()->changes['before'])->toHaveKey('logo_dark_path');
    });

    it('gère l\'icône de l\'onglet (favicon), indépendante des logos', function () {
        signedInAdmin();
        $this->getJson('/v1/branding')->assertOk()->assertJsonPath('data.favicon_url', null);
        $logo = $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('clair.png')])->json('data.logo_url');

        $icon = $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('icone.png', 256, 256), 'variant' => 'icon'])
            ->assertOk()->json('data.logo_url');

        expect($icon)->toContain('/images/branding/icon-')->toEndWith('.png');
        $this->getJson('/v1/branding')->assertJsonPath('data.favicon_url', $icon)->assertJsonPath('data.logo_url', $logo);
        $this->getJson('/v1/settings')->assertJsonPath('data.favicon_url', $icon)->assertJsonMissingPath('data.favicon_path');

        $this->deleteJson('/v1/settings/logo?variant=icon')->assertNoContent();
        $this->getJson('/v1/branding')->assertJsonPath('data.favicon_url', null)->assertJsonPath('data.logo_url', $logo);
        Storage::disk('public_images')->assertMissing('branding/'.basename($icon));
    });

    it('refuse une icône qui n\'est pas carrée ou trop petite', function (int $width, int $height) {
        signedInAdmin();

        $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('icone.png', $width, $height), 'variant' => 'icon'])
            ->assertStatus(422)->assertJsonValidationErrors('logo');
        expect(Storage::disk('public_images')->allFiles())->toBe([]);
    })->with([[240, 80], [32, 32]]);

    it('🛡️ refuse une variante de logo inconnue', function () {
        Storage::fake('public_images');
        signedInAdmin();
        $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('a.png'), 'variant' => '../x'])->assertStatus(422)->assertJsonValidationErrors('variant');
        $this->deleteJson('/v1/settings/logo?variant=autre')->assertStatus(422);
        $this->patchJson('/v1/settings', ['logo_dark_path' => 'branding/x.png'])->assertStatus(422);
        $this->patchJson('/v1/settings', ['favicon_path' => 'branding/x.png'])->assertStatus(422);
    });

    it('sert le logo (public, avec CORS pour le front) pour l\'insérer dans les PDF', function () {
        signedInAdmin();
        $this->getJson('/v1/branding/logo')->assertNotFound();
        $file = UploadedFile::fake()->image('logo.png', 120, 40);
        $this->postJson('/v1/settings/logo', ['logo' => $file])->assertOk();
        $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('sombre.png', 60, 20), 'variant' => 'dark'])->assertOk();
        auth('web')->logout();
        $this->flushSession();
        app('auth')->forgetGuards();

        $response = $this->get('/v1/branding/logo', ['Origin' => 'http://localhost:3000'])->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
        expect(getimagesizefromstring($response->streamedContent())[0] ?? null)->toBe(120);

        $dark = $this->get('/v1/branding/logo?variant=dark')->assertOk();
        expect(getimagesizefromstring($dark->streamedContent())[0] ?? null)->toBe(60);
        $this->get('/v1/branding/logo?variant=../../.env')->assertUnprocessable();
    });

    it('🛡️ réserve l\'envoi du logo aux rôles autorisés', function () {
        $this->actingAs(userWithRole('agent'), 'web');

        $this->postJson('/v1/settings/logo', ['logo' => UploadedFile::fake()->image('a.png')])->assertForbidden();
    });
});
