<?php

namespace App\Providers;

use App\Contracts\SettingsRepository;
use App\Enums\Permission;
use App\Infrastructure\Settings\CachedSettingsRepository;
use App\Infrastructure\Settings\EloquentSettingsRepository;
use App\Models\User;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Module « Paramètres » : composition du Decorator et règles d'accès.
 */
class SettingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SettingsRepository::class, fn ($app) => new CachedSettingsRepository(
            new EloquentSettingsRepository,
            $app->make(Cache::class),
        ));
    }

    public function boot(): void
    {
        Gate::define('viewSettings', fn (User $user) => $user->hasPermissionTo(Permission::SettingsView->value));
        Gate::define('manageSettings', fn (User $user) => $user->hasPermissionTo(Permission::SettingsManage->value));
    }
}
