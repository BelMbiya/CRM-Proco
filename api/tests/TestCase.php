<?php

namespace Tests;

use App\Models\User;
use Closure;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    public const FRONTEND_ORIGIN = 'http://localhost:3000';

    /** @var (Closure(Request): mixed)|null */
    private ?Closure $hibpResponder = null;

    /**
     * Remplace la réponse simulée de HIBP pour le test courant.
     *
     * @param  Closure(Request): mixed  $responder
     */
    public function fakeHibp(Closure $responder): void
    {
        $this->hibpResponder = $responder;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Toute requête de test se présente comme venant du front Next.js :
        // Sanctum active alors le mode SPA (session + CSRF).
        $this->withHeaders([
            'Origin' => self::FRONTEND_ORIGIN,
            'Referer' => self::FRONTEND_ORIGIN.'/',
            'Accept' => 'application/json',
        ]);

        // Aucun appel réseau réel pendant les tests. HIBP répond « aucun mot de passe compromis »,
        // sauf si le test fournit son propre répondeur via fakeHibp() (le premier faux enregistré gagne).
        Http::preventStrayRequests();
        Http::fake(['api.pwnedpasswords.com/*' => fn (Request $request) => $this->hibpResponder !== null
            ? ($this->hibpResponder)($request)
            : Http::response('')]);

        if (in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)) {
            $this->seed(RolesAndPermissionsSeeder::class);
        }
    }

    /**
     * Change d'utilisateur comme le ferait un autre navigateur : session vierge, gardes réinitialisés.
     * (Sanctum rejette, à juste titre, une session ouverte par un autre compte.)
     */
    public function switchUser(User $user): static
    {
        $this->flushSession();
        $this->resetAuthState();

        return $this->actingAs($user, 'web');
    }

    /**
     * Simule une nouvelle requête « à froid » : en production chaque requête PHP-FPM
     * repart de zéro, alors qu'en test les gardes d'authentification restent en mémoire.
     */
    protected function resetAuthState(): static
    {
        config(['auth.defaults.guard' => 'web']);
        $this->app['auth']->forgetGuards();

        return $this;
    }
}
