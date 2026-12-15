<?php

namespace App\Providers;

use App\Http\Middleware\EnsureFrontendRequestsAreStateful;
use App\Infrastructure\Database\PostgresSessionSettings;
use App\Infrastructure\Security\HibpPasswordVerifier;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\Questionnaire;
use App\Models\Role;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\Auth\TwoFactorChallenge;
use App\Support\ProductionReadiness;
use App\Support\QueueTopology;
use App\Support\Runtime;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful as SanctumStateful;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Session de même origine sans Referer (front en no-referrer) : voir la classe.
        $this->app->bind(SanctumStateful::class, EnsureFrontendRequestsAreStateful::class);

        // `extend` (et non `singleton`) : ValidationServiceProvider est différé et écraserait un binding simple.
        $this->app->extend(UncompromisedVerifier::class, fn ($verifier, $app) => new HibpPasswordVerifier(
            $app->make(HttpFactory::class),
            (int) config('crm.security.hibp_timeout'),
        ));

        $this->configureDatabaseGuardrails();
    }

    public function boot(): void
    {
        // En production, une instance mal configurée refuse de servir des requêtes HTTP.
        // La console reste disponible pour diagnostiquer (`php artisan crm:check-production`).
        if (Runtime::servesHttp(console: $this->app->runningInConsole(), octane: Runtime::isOctane())) {
            $this->app->make(ProductionReadiness::class)->enforce();
        }

        $this->configureTrustedProxies();
        $this->configureModels();
        $this->configureRateLimiting();
        $this->configureDevProcesses();
    }

    /**
     * `composer dev` / `php artisan dev` : le worker par défaut n'écoute que la file « default ».
     * Celui-ci traite TOUTES les files du CRM (alertes « high », e-mails « default », exports « low »),
     * et le planificateur tourne aussi (purge des exports, escalades SLA). Sans eux, les e-mails
     * d'invitation restent en file sans jamais partir.
     */
    private function configureDevProcesses(): void
    {
        if (Runtime::servesHttp(console: $this->app->runningInConsole(), octane: Runtime::isOctane()) || $this->app->isProduction()) {
            return;
        }

        DevCommands::artisan('queue:listen --queue=high,default,low --tries=3 --timeout=0', 'queue');
        // Traitements longs (exports, imports) : connexion dédiée, voir App\Support\QueueTopology.
        DevCommands::artisan('queue:listen '.QueueTopology::longConnection().' --queue='.QueueTopology::LONG_QUEUE.' --timeout=0', 'queue-long');
        DevCommands::artisan('schedule:work', 'scheduler');
        // Serveur WebSocket (US-2.4), seulement si la diffusion temps réel est configurée.
        if (config('broadcasting.default') === 'reverb') {
            DevCommands::artisan('reverb:start', 'reverb');
        }
        // API JSON uniquement : aucun asset Vite à servir (l'interface est l'application Next.js).
        DevCommands::except('vite');
    }

    /**
     * Profil choisi à l'exécution (et non dans config/database.php) : un `config:cache` lancé
     * en console ne doit pas figer le profil « console » pour les requêtes web.
     */
    private function configureDatabaseGuardrails(): void
    {
        // Un worker Octane est un processus console qui sert du HTTP : profil « web ».
        $profile = Runtime::databaseProfile(
            console: $this->app->runningInConsole(),
            unitTests: $this->app->runningUnitTests(),
            octane: Runtime::isOctane(),
        );

        $overrides = PostgresSessionSettings::connectionOverrides(
            $profile,
            pooler: config('crm.database.pooler'),
            consoleDatabase: config('crm.database.console_database'),
        );

        foreach ($overrides as $key => $value) {
            config(["database.connections.pgsql.{$key}" => $value]);
        }

        // Accès direct (sauvegardes, restauration d'essai) : garde-fous du profil, jamais de pooler.
        config(['database.connections.pgsql_direct.server_options' => PostgresSessionSettings::serverOptions($profile)]);
    }

    /**
     * Derrière un load balancer, sans proxys déclarés, toutes les requêtes auraient l'IP du proxy :
     * audit faux et rate limiting collectif. Aucun proxy n'est approuvé par défaut.
     */
    private function configureTrustedProxies(): void
    {
        /** @var list<string> $proxies */
        $proxies = config('crm.trusted_proxies', []);

        if ($proxies !== []) {
            TrustProxies::at($proxies);
        }
    }

    /**
     * Mode strict hors production : lazy loading (N+1), attributs inconnus ou absents
     * lèvent une exception au lieu d'échouer silencieusement.
     */
    private function configureModels(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Alias stables pour les relations polymorphes (audit, rôles) : la base et l'API exposent
        // « user », jamais un nom de classe PHP ; renommer une classe ne casse aucune donnée.
        // `enforce` : un modèle polymorphe non déclaré lève une erreur au lieu de fuiter sa classe.
        Relation::enforceMorphMap([
            'user' => User::class,
            'role' => Role::class,
            'customer' => Customer::class,
            'team' => Team::class,
            'ticket' => Ticket::class,
            'ticket_category' => TicketCategory::class,
            'ticket_comment' => TicketComment::class,
            'questionnaire' => Questionnaire::class,
            'campaign' => Campaign::class,
        ]);
        Route::model('questionnaire', Questionnaire::class);
        Route::model('campaign', Campaign::class);

        // Liaison explicite par ULID : les FormRequest d'action reçoivent toujours le modèle,
        // même si le contrôleur ne déclare pas le paramètre (sinon : chaîne brute).
        Route::model('ticket', Ticket::class);
        Route::model('customer', Customer::class);
        Route::model('category', TicketCategory::class);
        Route::model('team', Team::class);
    }

    /**
     * Limiteurs nommés. Compteurs atomiques (Redis en production) : sûrs entre workers parallèles.
     */
    private function configureRateLimiting(): void
    {
        // Pulvérisation de mots de passe depuis une même IP sur de nombreux comptes.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(30)->by('login-ip:'.$request->ip()));

        // Codes 2FA : par utilisateur authentifié ou en attente de second facteur.
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by(
            '2fa:'.($request->user()?->getAuthIdentifier() ?? TwoFactorChallenge::pendingUserId($request) ?? $request->ip()),
        ));

        // Mot de passe actuel : protège une session volée contre la force brute.
        RateLimiter::for('password-change', fn (Request $request) => Limit::perMinute(5)->by(
            'password:'.($request->user()?->getAuthIdentifier() ?? $request->ip()),
        ));

        RateLimiter::for('invitation-accept', fn (Request $request) => Limit::perMinute(10)->by('invitation:'.$request->ip()));
    }
}
