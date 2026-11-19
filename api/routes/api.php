<?php

/*
 * API v1 — préfixe `/v1` défini dans bootstrap/app.php.
 *
 * Règles :
 *  - toute route avec identifiant est protégée par une Policy (OWASP API1 — BOLA) ;
 *  - les routes métier passent par `two-factor.enrolled` ;
 *  - les routes qui modifient l'état d'authentification utilisent `block()` :
 *    les requêtes simultanées d'une même session sont sérialisées (pas d'écriture de session perdue).
 */

use App\Http\Controllers\Api\V1\Audit\AuditLogController;
use App\Http\Controllers\Api\V1\Auth\ActiveSessionController;
use App\Http\Controllers\Api\V1\Auth\CurrentUserController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorController;
use App\Http\Controllers\Api\V1\Authorization\PermissionController;
use App\Http\Controllers\Api\V1\Authorization\RoleController;
use App\Http\Controllers\Api\V1\Settings\SettingsController;
use App\Http\Controllers\Api\V1\Users\UserActivityController;
use App\Http\Controllers\Api\V1\Users\UserController;
use App\Http\Controllers\Api\V1\Users\UserInvitationController;
use App\Http\Controllers\Api\V1\Users\UserSessionController;
use App\Http\Controllers\Api\V1\Users\UserStatusController;
use Illuminate\Support\Facades\Route;

// --- Authentification (publique) ---------------------------------------------

Route::prefix('auth')->name('auth.')->group(function () {
    Route::post('login', [SessionController::class, 'store'])
        ->middleware('throttle:login')
        ->block(5, 5)
        ->name('login');

    Route::post('two-factor/challenge', [TwoFactorController::class, 'challenge'])
        ->middleware('throttle:two-factor')
        ->block(5, 5)
        ->name('two-factor.challenge');
});

Route::get('branding', [SettingsController::class, 'branding'])
    ->middleware('throttle:120,1')
    ->name('branding');

Route::post('invitations/accept', [UserInvitationController::class, 'accept'])
    ->middleware('throttle:invitation-accept')
    ->name('invitations.accept');

// --- Authentifié, accessible même sans 2FA (profil, déconnexion, enrôlement) ---

Route::middleware(['auth:sanctum', 'account.active'])->prefix('auth')->name('auth.')->group(function () {
    Route::get('me', CurrentUserController::class)->name('me');
    Route::post('logout', [SessionController::class, 'destroy'])->block(5, 5)->name('logout');

    Route::post('two-factor', [TwoFactorController::class, 'store'])->name('two-factor.store');
    Route::post('two-factor/confirm', [TwoFactorController::class, 'confirm'])
        ->middleware('throttle:two-factor')
        ->block(5, 5)
        ->name('two-factor.confirm');
});

// --- Authentifié + 2FA conforme au rôle ---------------------------------------

Route::middleware(['auth:sanctum', 'account.active', 'two-factor.enrolled'])->group(function () {
    Route::prefix('auth')->name('auth.')->group(function () {
        Route::delete('two-factor', [TwoFactorController::class, 'destroy'])->name('two-factor.destroy');
        Route::put('password', PasswordController::class)
            ->middleware('throttle:password-change')
            ->block(5, 5)
            ->name('password.update');

        Route::get('sessions', [ActiveSessionController::class, 'index'])->name('sessions.index');
        Route::delete('sessions', [ActiveSessionController::class, 'destroyOthers'])
            ->middleware('throttle:password-change')
            ->name('sessions.destroy-others');
        Route::delete('sessions/{session}', [ActiveSessionController::class, 'destroy'])
            ->name('sessions.destroy');
    });

    // Journal d'audit : lecture seule (aucune route PUT/PATCH/DELETE → 405).
    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('audit-logs.show');

    Route::get('settings', [SettingsController::class, 'show'])->name('settings.show');
    Route::patch('settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('settings/logo', [SettingsController::class, 'uploadLogo'])->name('settings.logo.store');
    Route::delete('settings/logo', [SettingsController::class, 'removeLogo'])->name('settings.logo.destroy');

    Route::get('permissions', PermissionController::class)->name('permissions.index');
    Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
    Route::put('roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->name('roles.permissions.update');

    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('{user}', [UserController::class, 'show'])->name('show');
        Route::patch('{user}', [UserController::class, 'update'])->name('update');
        Route::post('{user}/deactivate', [UserStatusController::class, 'deactivate'])->name('deactivate');
        Route::post('{user}/activate', [UserStatusController::class, 'activate'])->name('activate');
        Route::post('{user}/invitation', [UserInvitationController::class, 'store'])->name('invitation.store');
        Route::get('{user}/activity', UserActivityController::class)->name('activity');
        Route::post('{user}/sessions/revoke', [UserSessionController::class, 'revokeAll'])->name('sessions.revoke');
    });
});
