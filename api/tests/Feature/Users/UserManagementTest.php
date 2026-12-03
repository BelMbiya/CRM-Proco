<?php

/*
 * US-0.5 — Gestion des utilisateurs et journal de leurs actions.
 */

use App\Exceptions\Http\ProblemException;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Users\LastSuperAdminGuard;
use Illuminate\Support\Facades\DB;

// --- Liste -------------------------------------------------------------------

describe('liste', function () {
    it('liste les utilisateurs avec pagination et rôles', function () {
        signedInAdmin();
        userWithRole('agent');
        userWithRole('supervisor');

        $response = $this->getJson('/v1/users')->assertOk();

        $response->assertJsonStructure([
            'data' => [['id', 'username', 'name', 'email', 'roles', 'is_active', 'invitation_pending', 'two_factor_enabled']],
            'meta' => ['current_page', 'per_page', 'total'],
        ])->assertJsonPath('meta.total', 3)->assertJsonPath('meta.per_page', 25);
    });

    it('recherche dans le nom, l\'e-mail et le username, sans tenir compte de la casse', function (string $term) {
        signedInAdmin();
        userWithRole('agent', ['name' => 'Fatoumata Konaté', 'username' => 'f.konate', 'email' => 'fatou@proco.test']);
        userWithRole('agent', ['name' => 'Ibrahim Sow', 'username' => 'i.sow', 'email' => 'ibrahim@proco.test']);

        $this->getJson('/v1/users?filter[search]='.urlencode($term))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.username', 'f.konate');
    })->with(['FATOUMATA', 'konat', 'fatou@', 'f.kon']);

    it('🛡️ traite les jokers SQL de la recherche comme du texte', function () {
        signedInAdmin();
        userWithRole('agent', ['name' => 'Ibrahim Sow']);

        $this->getJson('/v1/users?filter[search]='.urlencode('%'))->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/v1/users?filter[search]='.urlencode('_'))->assertOk()->assertJsonPath('meta.total', 0);
    });

    it('filtre par rôle', function () {
        signedInAdmin();
        userWithRole('agent');
        userWithRole('agent');
        userWithRole('supervisor');

        $this->getJson('/v1/users?filter[role]=agent')->assertOk()->assertJsonPath('meta.total', 2);
    });

    it('filtre par statut', function (string $status, int $expected) {
        signedInAdmin();
        userWithRole('agent');
        userWithRole('agent', ['is_active' => false]);
        userWithRole('agent', ['password' => null]);

        $this->getJson("/v1/users?filter[status]={$status}")->assertOk()->assertJsonPath('meta.total', $expected);
    })->with([
        'actifs (admin + agent actif ; les invités sont à part)' => ['active', 2],
        'désactivés' => ['inactive', 1],
        'invitation en attente' => ['invited', 1],
    ]);

    it('trie selon les colonnes autorisées', function () {
        signedInAdmin()->update(['name' => 'Mariam Kone']); // nom fixe : un nom aléatoire pouvait passer avant « Aïcha »
        userWithRole('agent', ['name' => 'Zoé Zan']);
        userWithRole('agent', ['name' => 'Aïcha Ba']);

        $this->getJson('/v1/users?sort=name')->assertOk()->assertJsonPath('data.0.name', 'Aïcha Ba');
        $this->getJson('/v1/users?sort=-name')->assertOk()->assertJsonPath('data.0.name', 'Zoé Zan');
    });

    it('🛡️ refuse un filtre ou un tri inconnu (400)', function (string $query) {
        signedInAdmin();

        $this->getJson("/v1/users?{$query}")
            ->assertStatus(400)
            ->assertJsonPath('type', 'https://crm.local/problems/invalid-query-parameter');
    })->with([
        'filtre inconnu' => 'filter[password]=x',
        'tri inconnu' => 'sort=password',
        'tri injecté' => 'sort=name;drop table users',
        'statut inconnu' => 'filter[status]=deleted',
        'rôle inconnu' => 'filter[role]=god',
    ]);

    it('🛡️ limite la taille de page à 100', function () {
        signedInAdmin();

        $this->getJson('/v1/users?per_page=101')->assertStatus(422);
        $this->getJson('/v1/users?per_page=0')->assertStatus(422);
        $this->getJson('/v1/users?per_page=100')->assertOk();
    });

    it('⚡ exécute un nombre de requêtes constant (pas de N+1)', function () {
        signedInAdmin();

        // Mesure sur une requête « à chaud » : la création d'utilisateurs vide le cache des
        // permissions, qui est rechargé une fois (coût fixe, sans rapport avec le N+1).
        $measure = function (): int {
            $this->getJson('/v1/users')->assertOk();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/v1/users')->assertOk();

            return count(DB::getQueryLog());
        };

        User::factory()->count(3)->create()->each->assignRole('agent');
        $few = $measure();

        User::factory()->count(20)->create()->each->assignRole('agent');
        $many = $measure();

        expect($many)->toBe($few);
    });

    it('est accessible aux superviseurs et au rôle qualité', function (string $role) {
        $user = userWithRole($role);
        enableTwoFactor($user);
        $this->actingAs($user, 'web');

        $this->getJson('/v1/users')->assertOk();
    })->with(['supervisor', 'quality']);

    it('🛡️ refuse un agent et journalise la tentative', function () {
        $agent = userWithRole('agent');
        $this->actingAs($agent, 'web');

        $this->getJson('/v1/users')->assertForbidden();

        $log = AuditLog::query()->where('action', 'security.access_denied')->sole();
        expect($log->actor_id)->toBe($agent->id)
            ->and($log->metadata)->toMatchArray(['method' => 'GET', 'route' => 'users.index']);
    });
});

// --- Détail ------------------------------------------------------------------

it('affiche un utilisateur', function () {
    signedInAdmin();
    $agent = userWithRole('agent');

    $this->getJson("/v1/users/{$agent->ulid}")->assertOk()->assertJsonPath('data.id', $agent->ulid);
});

// --- Modification ------------------------------------------------------------

describe('modification', function () {
    it('modifie nom, username et e-mail, avec audit avant/après', function () {
        $admin = signedInAdmin();
        $agent = userWithRole('agent', ['name' => 'Ancien Nom', 'username' => 'ancien']);

        $this->patchJson("/v1/users/{$agent->ulid}", ['name' => 'Nouveau Nom', 'username' => 'Nouveau', 'email' => 'nouveau@proco.test'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nouveau Nom')
            ->assertJsonPath('data.username', 'nouveau');

        $log = AuditLog::query()->where('action', 'user.updated')->sole();
        expect($log->actor_id)->toBe($admin->id)
            ->and($log->changes['before'])->toMatchArray(['name' => 'Ancien Nom', 'username' => 'ancien'])
            ->and($log->changes['after'])->toMatchArray(['name' => 'Nouveau Nom', 'username' => 'nouveau']);
    });

    it('change le rôle', function () {
        signedInAdmin();
        $agent = userWithRole('agent');

        $this->patchJson("/v1/users/{$agent->ulid}", ['role' => 'supervisor'])
            ->assertOk()
            ->assertJsonPath('data.roles', ['supervisor']);

        expect(AuditLog::query()->where('action', 'user.updated')->sole()->changes)
            ->toMatchArray(['before' => ['role' => 'agent'], 'after' => ['role' => 'supervisor']]);
    });

    it('🛡️ interdit d\'attribuer un rôle supérieur au sien', function () {
        signedInAdmin();
        $agent = userWithRole('agent');

        $this->patchJson("/v1/users/{$agent->ulid}", ['role' => 'super-admin'])->assertForbidden();
        expect($agent->fresh()->getRoleNames()->all())->toBe(['agent']);
    });

    it('🛡️ interdit de modifier un utilisateur de rang supérieur', function () {
        signedInAdmin();
        $superAdmin = userWithRole('super-admin');

        $this->patchJson("/v1/users/{$superAdmin->ulid}", ['name' => 'Piraté'])->assertForbidden();
    });

    it('🛡️ interdit de changer son propre rôle', function () {
        $admin = signedInAdmin();

        $this->patchJson("/v1/users/{$admin->ulid}", ['role' => 'agent'])->assertForbidden();
    });

    it('🛡️ ignore les champs sensibles injectés', function () {
        signedInAdmin();
        $agent = userWithRole('agent');
        $hash = $agent->password;

        $this->patchJson("/v1/users/{$agent->ulid}", [
            'name' => 'Ok',
            'password' => 'Mot-De-Passe-Impose-1',
            'is_active' => false,
            'two_factor_confirmed_at' => null,
        ])->assertOk();

        $fresh = $agent->fresh();
        expect($fresh->password)->toBe($hash)->and($fresh->is_active)->toBeTrue();
    });

    it('🛡️ refuse un username ou un e-mail déjà pris', function () {
        signedInAdmin();
        userWithRole('agent', ['username' => 'pris', 'email' => 'pris@proco.test']);
        $agent = userWithRole('agent');

        $this->patchJson("/v1/users/{$agent->ulid}", ['username' => 'PRIS'])->assertStatus(422);
        $this->patchJson("/v1/users/{$agent->ulid}", ['email' => 'pris@proco.test'])->assertStatus(422);
    });

    it('accepte de garder son propre username inchangé', function () {
        signedInAdmin();
        $agent = userWithRole('agent', ['username' => 'garde']);

        $this->patchJson("/v1/users/{$agent->ulid}", ['username' => 'garde', 'name' => 'X Y'])->assertOk();
    });

    it('🛡️ refuse la modification à un superviseur (sans permission)', function () {
        $supervisor = userWithRole('supervisor');
        enableTwoFactor($supervisor);
        $this->actingAs($supervisor, 'web');

        $this->patchJson('/v1/users/'.userWithRole('agent')->ulid, ['name' => 'X'])->assertForbidden();
    });
});

// --- Activation / désactivation -----------------------------------------------

describe('désactivation', function () {
    it('désactive un agent et journalise', function () {
        signedInAdmin();
        $agent = userWithRole('agent');

        $this->postJson("/v1/users/{$agent->ulid}/deactivate")->assertNoContent();

        expect($agent->fresh()->is_active)->toBeFalse();
        expect(AuditLog::query()->where('action', 'user.deactivated')->exists())->toBeTrue();
    });

    it('🛡️ coupe immédiatement la session d\'un compte désactivé', function () {
        $agent = userWithRole('agent');
        signIn($agent)->assertNoContent();

        $agent->forceFill(['is_active' => false])->save();

        $this->resetAuthState()->getJson('/v1/auth/me')->assertUnauthorized();
    });

    it('réactive un compte', function () {
        signedInAdmin();
        $agent = userWithRole('agent', ['is_active' => false]);

        $this->postJson("/v1/users/{$agent->ulid}/activate")->assertNoContent();

        expect($agent->fresh()->is_active)->toBeTrue();
        expect(AuditLog::query()->where('action', 'user.activated')->exists())->toBeTrue();
    });

    it('🛡️ interdit de se désactiver soi-même', function () {
        $admin = signedInAdmin();

        $this->postJson("/v1/users/{$admin->ulid}/deactivate")->assertForbidden();
        expect($admin->fresh()->is_active)->toBeTrue();
    });

    it('🛡️ interdit de désactiver un rang supérieur', function () {
        signedInAdmin();
        $superAdmin = userWithRole('super-admin');

        $this->postJson("/v1/users/{$superAdmin->ulid}/deactivate")->assertForbidden();
    });

    it('🛡️ refuse la désactivation à un superviseur', function () {
        $supervisor = userWithRole('supervisor');
        enableTwoFactor($supervisor);
        $this->actingAs($supervisor, 'web');

        $this->postJson('/v1/users/'.userWithRole('agent')->ulid.'/deactivate')->assertForbidden();
    });
});

// --- Dernier Super Admin (concurrence) ----------------------------------------

describe('dernier super admin', function () {
    it('⚡ refuse de retirer le dernier super admin actif', function () {
        $only = userWithRole('super-admin');

        app(LastSuperAdminGuard::class)->ensureAnotherRemains($only);
    })->throws(ProblemException::class);

    it('autorise le retrait s\'il en reste un autre actif', function () {
        $first = userWithRole('super-admin');
        userWithRole('super-admin');

        app(LastSuperAdminGuard::class)->ensureAnotherRemains($first);

        expect(true)->toBeTrue();
    });

    it('⚡ ne compte pas un super admin désactivé comme restant', function () {
        $active = userWithRole('super-admin');
        userWithRole('super-admin', ['is_active' => false]);

        app(LastSuperAdminGuard::class)->ensureAnotherRemains($active);
    })->throws(ProblemException::class);

    it('⚡ protège aussi la rétrogradation via l\'API', function () {
        $a = signedInAdmin('super-admin');
        $b = userWithRole('super-admin');

        // A rétrograde B : autorisé, A reste super admin.
        $this->patchJson("/v1/users/{$b->ulid}", ['role' => 'admin'])->assertOk();

        // B (désormais admin) ne peut plus agir sur A : rang supérieur.
        // Nouvelle session : Sanctum rejette (à juste titre) une session ouverte par un autre compte.
        enableTwoFactor($b);
        $this->flushSession();
        $this->resetAuthState()->actingAs($b->fresh(), 'web');
        $this->patchJson("/v1/users/{$a->ulid}", ['role' => 'admin'])->assertForbidden();
    });
});

// --- Journal d'activité -------------------------------------------------------

describe('journal d\'activité', function () {
    it('liste les actions d\'un utilisateur, des plus récentes aux plus anciennes, par curseur', function () {
        signedInAdmin();
        $agent = userWithRole('agent');
        foreach (['a.one', 'a.two', 'a.three'] as $action) {
            AuditLog::query()->create(['actor_id' => $agent->id, 'action' => $action]);
        }

        $response = $this->getJson("/v1/users/{$agent->ulid}/activity?per_page=2")->assertOk();

        expect(array_column($response->json('data'), 'action'))->toBe(['a.three', 'a.two']);
        expect($response->json('meta.next_cursor'))->not->toBeNull();

        $next = $this->getJson("/v1/users/{$agent->ulid}/activity?per_page=2&cursor=".$response->json('meta.next_cursor'))->assertOk();
        expect(array_column($next->json('data'), 'action'))->toBe(['a.one']);
    });

    it('🛡️ exige la permission audit.view', function () {
        $agent = userWithRole('agent');
        $this->actingAs(userWithRole('agent'), 'web');

        $this->getJson("/v1/users/{$agent->ulid}/activity")->assertForbidden();
    });
});
