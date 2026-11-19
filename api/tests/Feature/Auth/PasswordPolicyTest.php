<?php

/*
 * US-0.4 — Politique de mot de passe et changement de mot de passe.
 */

use App\Infrastructure\Security\HibpPasswordVerifier;
use App\Models\AuditLog;
use App\Rules\PasswordPolicy;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;

function validatePassword(string $password, string $name = 'Awa Diallo', string $email = 'awa.diallo@proco.test'): Illuminate\Validation\Validator
{
    return Validator::make(
        ['password' => $password, 'password_confirmation' => $password],
        ['password' => PasswordPolicy::rules(name: $name, email: $email)],
    );
}

function changePassword(string $current, string $new = 'Nouvelle-Phrase-Solide-77'): TestResponse
{
    return test()->putJson('/v1/auth/password', [
        'current_password' => $current,
        'password' => $new,
        'password_confirmation' => $new,
    ]);
}

// --- Règles ------------------------------------------------------------------

it('accepte un mot de passe solide', function () {
    expect(validatePassword('Une-Phrase-Tres-Solide-42')->passes())->toBeTrue();
});

it('refuse moins de 12 caractères', function () {
    expect(validatePassword('Court-12345')->fails())->toBeTrue();
});

it('refuse plus de 128 caractères', function () {
    expect(validatePassword(str_repeat('Ab1-', 33))->fails())->toBeTrue();
});

it('refuse un mot de passe qui contient l\'identifiant de l\'e-mail ou le nom', function (string $password) {
    expect(validatePassword($password)->fails())->toBeTrue();
})->with([
    'partie locale de l\'e-mail' => 'awa.diallo-2026!',
    'e-mail complet' => 'awa.diallo@proco.test',
    'nom sans espace, casse différente' => 'AWADIALLO-secret-99',
]);

it('refuse la confirmation différente', function () {
    $validator = Validator::make(
        ['password' => 'Une-Phrase-Tres-Solide-42', 'password_confirmation' => 'autre'],
        ['password' => PasswordPolicy::rules(name: 'X', email: 'x@proco.test')],
    );

    expect($validator->fails())->toBeTrue();
});

// --- HIBP (k-anonymat) -------------------------------------------------------

it('refuse un mot de passe connu comme compromis', function () {
    $password = 'Une-Phrase-Compromise-42';
    $suffix = substr(strtoupper(sha1($password)), 5);
    $this->fakeHibp(fn () => Http::response("{$suffix}:1337\r\nABCDEF:1"));

    expect(validatePassword($password)->fails())->toBeTrue();
});

it('🛡️ n\'envoie que les 5 premiers caractères du hash SHA-1 (k-anonymat)', function () {
    $password = 'Une-Phrase-Tres-Solide-42';
    $hash = strtoupper(sha1($password));

    validatePassword($password)->passes();

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.pwnedpasswords.com/range/'.substr($hash, 0, 5)
        && ! str_contains($request->url().$request->body(), substr($hash, 5)));
});

it('⚡ accepte et journalise si HIBP est indisponible (ne bloque jamais la plateforme)', function () {
    Log::spy();
    $this->fakeHibp(fn () => throw new ConnectionException('timeout'));

    expect(validatePassword('Une-Phrase-Tres-Solide-42')->passes())->toBeTrue();

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'HIBP'))->once();
});

it('⚡ applique un délai maximal de 3 secondes à HIBP', function () {
    $verifier = app(UncompromisedVerifier::class);

    expect($verifier)->toBeInstanceOf(HibpPasswordVerifier::class)
        ->and((fn () => $this->timeout)->call($verifier))->toBe(3);
});

// --- Changement de mot de passe ----------------------------------------------

describe('changement de mot de passe', function () {
    beforeEach(function () {
        $this->user = userWithRole('agent', ['name' => 'Moussa Traore', 'email' => 'moussa@proco.test']);
        signIn($this->user)->assertNoContent();
    });

    it('change le mot de passe et journalise', function () {
        changePassword(TEST_PASSWORD)->assertNoContent();

        $fresh = $this->user->fresh();
        expect(Hash::check('Nouvelle-Phrase-Solide-77', $fresh->password))->toBeTrue()
            ->and($fresh->password_changed_at)->not->toBeNull();
        expect(AuditLog::query()->where('action', 'auth.password.changed')->exists())->toBeTrue();
    });

    it('garde la session courante ouverte', function () {
        changePassword(TEST_PASSWORD)->assertNoContent();

        $this->resetAuthState()->getJson('/v1/auth/me')->assertOk();
    });

    it('🛡️ révoque les autres sessions après un changement de mot de passe', function () {
        // Le mot de passe est changé depuis un autre appareil :
        $this->user->forceFill(['password' => 'Changee-Ailleurs-Solide-88'])->save();

        // la session de cet appareil est rejetée à la requête suivante.
        $this->resetAuthState()->getJson('/v1/auth/me')->assertUnauthorized();
    });

    it('🛡️ exige le mot de passe actuel', function () {
        changePassword('mauvais')
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['current_password']]);
    });

    it('🛡️ limite les essais du mot de passe actuel (session volée)', function () {
        foreach (range(1, 5) as $_) {
            changePassword('mauvais')->assertStatus(422);
        }

        changePassword(TEST_PASSWORD)->assertStatus(429);
    });

    it('applique la politique au nouveau mot de passe', function () {
        changePassword(TEST_PASSWORD, 'moussa-2026-secret')->assertStatus(422);
    });

    it('🛡️ ne renvoie ni ne journalise jamais le mot de passe', function () {
        $response = changePassword(TEST_PASSWORD);

        expect($response->getContent())->toBe('');
        expect(AuditLog::query()->get()->toJson())
            ->not->toContain('Nouvelle-Phrase-Solide-77')
            ->not->toContain(TEST_PASSWORD);
    });

    it('🛡️ exige une session (401)', function () {
        $this->postJson('/v1/auth/logout');
        $this->resetAuthState();

        changePassword(TEST_PASSWORD)->assertUnauthorized();
    });
});
