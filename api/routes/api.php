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

use App\Http\Controllers\Api\V1\Administration\CategoryController;
use App\Http\Controllers\Api\V1\Administration\TeamController;
use App\Http\Controllers\Api\V1\Audit\AuditLogController;
use App\Http\Controllers\Api\V1\Auth\ActiveSessionController;
use App\Http\Controllers\Api\V1\Auth\CurrentUserController;
use App\Http\Controllers\Api\V1\Auth\InitialPasswordController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorController;
use App\Http\Controllers\Api\V1\Authorization\PermissionController;
use App\Http\Controllers\Api\V1\Authorization\RoleController;
use App\Http\Controllers\Api\V1\Campaigns\AgentBaseController;
use App\Http\Controllers\Api\V1\Campaigns\CallDeskController;
use App\Http\Controllers\Api\V1\Campaigns\CampaignContactController;
use App\Http\Controllers\Api\V1\Campaigns\CampaignController;
use App\Http\Controllers\Api\V1\Campaigns\CampaignExportController;
use App\Http\Controllers\Api\V1\Campaigns\CampaignResultsController;
use App\Http\Controllers\Api\V1\Campaigns\CampaignStatisticsController;
use App\Http\Controllers\Api\V1\Campaigns\CampaignStatisticsExportController;
use App\Http\Controllers\Api\V1\Campaigns\QuestionnaireController;
use App\Http\Controllers\Api\V1\Customers\CustomerController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\Reporting\ActivityController;
use App\Http\Controllers\Api\V1\Settings\SettingsController;
use App\Http\Controllers\Api\V1\System\SystemHealthController;
use App\Http\Controllers\Api\V1\Tickets\SavedViewController;
use App\Http\Controllers\Api\V1\Tickets\TicketActivityController;
use App\Http\Controllers\Api\V1\Tickets\TicketAttachmentController;
use App\Http\Controllers\Api\V1\Tickets\TicketController;
use App\Http\Controllers\Api\V1\Tickets\TicketExportController;
use App\Http\Controllers\Api\V1\Tickets\TicketPvController;
use App\Http\Controllers\Api\V1\Tickets\TicketReferenceDataController;
use App\Http\Controllers\Api\V1\Tickets\TicketWorkflowController;
use App\Http\Controllers\Api\V1\Users\UserActivityController;
use App\Http\Controllers\Api\V1\Users\UserController;
use App\Http\Controllers\Api\V1\Users\UserInvitationController;
use App\Http\Controllers\Api\V1\Users\UserSessionController;
use App\Http\Controllers\Api\V1\Users\UserStatusController;
use App\Http\Controllers\Api\V1\Users\UserTemporaryPasswordController;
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
    ->middleware('throttle:120,1,branding')
    ->name('branding');

Route::get('branding/logo', [SettingsController::class, 'logo'])
    ->middleware('throttle:120,1,branding-logo')
    ->name('branding.logo');

Route::post('invitations/accept', [UserInvitationController::class, 'accept'])
    ->middleware('throttle:invitation-accept')
    ->name('invitations.accept');

// --- Authentifié, accessible même sans 2FA (profil, déconnexion, enrôlement) ---

Route::middleware(['auth:sanctum', 'account.active'])->prefix('auth')->name('auth.')->group(function () {
    Route::get('me', CurrentUserController::class)->name('me');
    Route::post('logout', [SessionController::class, 'destroy'])->block(5, 5)->name('logout');

    // Première connexion : choisir son mot de passe (avant tout, y compris la 2FA).
    Route::post('password/initial', InitialPasswordController::class)
        ->middleware('throttle:password-change')
        ->block(5, 5)
        ->name('password.initial');

    Route::middleware('password.changed')->group(function () {
        Route::post('two-factor', [TwoFactorController::class, 'store'])->name('two-factor.store');
        Route::post('two-factor/confirm', [TwoFactorController::class, 'confirm'])
            ->middleware('throttle:two-factor')
            ->block(5, 5)
            ->name('two-factor.confirm');
    });
});

// --- Authentifié, mot de passe personnel choisi, 2FA conforme au rôle ---------------------------------------

Route::middleware(['auth:sanctum', 'account.active', 'password.changed', 'two-factor.enrolled'])->group(function () {
    Route::prefix('auth')->name('auth.')->group(function () {
        Route::delete('two-factor', [TwoFactorController::class, 'destroy'])->name('two-factor.destroy');
        Route::post('two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])
            ->middleware('throttle:password-change')
            ->block(5, 5)
            ->name('two-factor.recovery-codes');
        Route::put('password', PasswordController::class)
            ->middleware('throttle:password-change')
            ->block(5, 5)
            ->name('password.update');

        Route::get('sessions', [ActiveSessionController::class, 'index'])->name('sessions.index');
        Route::post('sessions/revoke-others', [ActiveSessionController::class, 'destroyOthers'])
            ->middleware('throttle:password-change')
            ->name('sessions.destroy-others');
        Route::delete('sessions/{session}', [ActiveSessionController::class, 'destroy'])
            ->name('sessions.destroy');
    });

    // Supervision du système (US-4.3) : santé, métriques, sauvegardes — permission system.monitor.
    Route::get('system/health', [SystemHealthController::class, 'show'])
        ->middleware('throttle:60,1,system-health')
        ->name('system.health');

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

    Route::prefix('customers')->name('customers.')->group(function () {
        Route::get('/', [CustomerController::class, 'index'])->name('index');
        Route::post('/', [CustomerController::class, 'store'])->name('store');
        Route::post('lookup', [CustomerController::class, 'lookup'])->middleware('throttle:240,1,customer-lookup')->name('lookup');
        Route::get('{customer}', [CustomerController::class, 'show'])->name('show');
        Route::patch('{customer}', [CustomerController::class, 'update'])->name('update');
    });

    // Administration du référentiel des tickets (US-1.9).
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('ticket-categories', [CategoryController::class, 'index'])->name('ticket-categories.index');
        Route::post('ticket-categories', [CategoryController::class, 'store'])->name('ticket-categories.store');
        // Déclarée avant {category} : « order » n'est pas un identifiant.
        Route::put('ticket-categories/order', [CategoryController::class, 'reorder'])->name('ticket-categories.reorder');
        Route::patch('ticket-categories/{category}', [CategoryController::class, 'update'])->name('ticket-categories.update');
        Route::delete('ticket-categories/{category}', [CategoryController::class, 'destroy'])->name('ticket-categories.destroy');
        Route::put('ticket-categories/{category}/teams', [CategoryController::class, 'syncTeams'])->name('ticket-categories.teams.sync');

        Route::get('teams', [TeamController::class, 'index'])->name('teams.index');
        Route::post('teams', [TeamController::class, 'store'])->name('teams.store');
        Route::patch('teams/{team}', [TeamController::class, 'update'])->name('teams.update');
        Route::put('teams/{team}/members', [TeamController::class, 'syncMembers'])->name('teams.members.sync');
        Route::put('teams/{team}/categories', [TeamController::class, 'syncCategories'])->name('teams.categories.sync');
    });

    // Tableau de bord (US-2.5) : indicateurs sur le périmètre visible.
    Route::get('dashboard', DashboardController::class)->middleware('throttle:60,1,dashboard')->name('dashboard');

    // Vues sauvegardées de la file (US-2.6).
    Route::get('saved-views', [SavedViewController::class, 'index'])->name('saved-views.index');
    Route::post('saved-views', [SavedViewController::class, 'store'])->name('saved-views.store');
    Route::delete('saved-views/{view}', [SavedViewController::class, 'destroy'])->name('saved-views.destroy');

    // Questionnaires d'appel versionnés (US-3.2) — conception réservée à campaigns.manage.
    Route::prefix('questionnaires')->name('questionnaires.')->controller(QuestionnaireController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{questionnaire}', 'show')->name('show');
        Route::patch('{questionnaire}', 'update')->name('update');
        Route::post('{questionnaire}/draft', 'newDraft')->name('draft.store');
        Route::put('{questionnaire}/draft', 'saveDraft')->name('draft.update');
        Route::delete('{questionnaire}/draft', 'discardDraft')->name('draft.destroy');
        Route::post('{questionnaire}/publish', 'publish')->name('publish');
        Route::get('{questionnaire}/versions/{number}', 'version')->whereNumber('number')->name('versions.show');
    });

    // Statistiques des campagnes (US-3.10) : avant `{campaign}`, qui capterait ce chemin.
    Route::get('campaigns/statistics', CampaignStatisticsController::class)->middleware('throttle:60,1,campaign-statistics')->name('campaigns.statistics');
    Route::get('campaigns/statistics/export', [CampaignStatisticsExportController::class, 'excel'])->middleware('throttle:10,1,campaign-statistics-export')->name('campaigns.statistics.export');
    Route::post('campaigns/statistics/pdf', [CampaignStatisticsExportController::class, 'pdf'])->middleware('throttle:10,1,campaign-statistics-export')->name('campaigns.statistics.pdf');

    // Campagnes d'appels sortants (US-3.3).
    Route::prefix('campaigns')->name('campaigns.')->controller(CampaignController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{campaign}', 'show')->name('show');
        Route::patch('{campaign}', 'update')->name('update');
        Route::delete('{campaign}', 'destroy')->name('destroy');
        Route::post('{campaign}/transitions', 'transition')->name('transitions.store');
    });

    // Liste d'appels (US-3.4) et poste d'appel (US-3.5). scopeBindings : un contact ou un
    // import d'une autre campagne répond 404.
    Route::prefix('campaigns/{campaign}')->name('campaigns.')->scopeBindings()->group(function () {
        Route::post('contact-imports', [CampaignContactController::class, 'import'])->middleware('throttle:10,1,contact-imports')->name('contact-imports.store');
        Route::get('contact-imports/{import}', [CampaignContactController::class, 'showImport'])->name('contact-imports.show');
        Route::post('contacts', [CampaignContactController::class, 'store'])->name('contacts.store');
        Route::get('progress', [CampaignContactController::class, 'progress'])->name('progress');
        Route::post('customer-imports/preview', [CampaignContactController::class, 'previewCustomers'])->middleware('throttle:60,1,customer-preview')->name('customer-imports.preview');
        Route::post('customer-imports', [CampaignContactController::class, 'importCustomers'])->middleware('throttle:10,1,customer-imports')->name('customer-imports.store');

        // Bases d'appel par agent (US-B2) : répartition et retrait par le pilotage.
        Route::get('assignments', [AgentBaseController::class, 'index'])->name('assignments.index');
        Route::post('assignments', [AgentBaseController::class, 'store'])->middleware('throttle:30,1,campaign-assignments')->name('assignments.store');
        Route::delete('assignments/{agent}', [AgentBaseController::class, 'destroy'])->name('assignments.destroy')->withoutScopedBindings();

        Route::post('calls/next', [CallDeskController::class, 'next'])->name('calls.next');
        Route::post('calls/dial', [CallDeskController::class, 'dial'])->middleware('throttle:30,1,call-dial')->name('calls.dial');
        Route::get('calls/callbacks', [CallDeskController::class, 'callbacks'])->name('calls.callbacks');
        Route::get('calls/base', [CallDeskController::class, 'base'])->name('calls.base');
        Route::post('calls/{contact}/outcome', [CallDeskController::class, 'finish'])->name('calls.outcome');
        Route::post('calls/{contact}/release', [CallDeskController::class, 'release'])->name('calls.release');

        // Résultats (US-3.6 à US-3.8) : appels passés, PV, rapport, exports Excel.
        Route::get('calls', [CampaignResultsController::class, 'index'])->name('calls.index');
        Route::get('calls/{attempt}', [CampaignResultsController::class, 'show'])->name('calls.show');
        Route::post('calls/{attempt}/pv', [CampaignResultsController::class, 'pv'])->name('calls.pv');
        Route::get('calls/{attempt}/pv/excel', [CampaignResultsController::class, 'pvExcel'])->middleware('throttle:60,1,pv-excel')->name('calls.pv.excel');
        Route::get('report', [CampaignResultsController::class, 'report'])->name('report');
        Route::post('exports', [CampaignExportController::class, 'store'])->middleware('throttle:10,1,campaign-exports')->name('exports.store');
        Route::get('exports/{export}', [CampaignExportController::class, 'show'])->name('exports.show');
        Route::get('exports/{export}/download', [CampaignExportController::class, 'download'])->name('exports.download');
    });

    Route::post('tickets/{ticket}/pv', TicketPvController::class)->name('tickets.pv');
    Route::get('tickets/{ticket}/pv/excel', [TicketPvController::class, 'excel'])->middleware('throttle:60,1,pv-excel')->name('tickets.pv.excel');

    // Centre de notifications (US-2.3) : uniquement celles de l'utilisateur connecté.
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('tickets/{ticket}/seen', [NotificationController::class, 'markTicketSeen'])->name('tickets.seen');

    // Activité des agents (US-2.8) : la mienne, ou celle des agents de mon périmètre.
    Route::get('activity', [ActivityController::class, 'show'])->name('activity.show');
    Route::get('activity/agents', [ActivityController::class, 'agents'])->name('activity.agents');
    Route::patch('auth/notification-preferences', [NotificationController::class, 'updatePreferences'])->name('auth.notification-preferences');

    // Exports Excel de la file (US-1.10) : limités en débit, fichiers privés à leur auteur.
    Route::post('ticket-exports', [TicketExportController::class, 'store'])
        ->middleware('throttle:10,1,ticket-exports')
        ->name('ticket-exports.store');
    Route::get('ticket-exports/{export}', [TicketExportController::class, 'show'])->name('ticket-exports.show');
    Route::get('ticket-exports/{export}/download', [TicketExportController::class, 'download'])
        ->middleware('throttle:30,1,ticket-export-downloads')
        ->name('ticket-exports.download');

    Route::get('ticket-categories', [TicketReferenceDataController::class, 'categories'])->name('ticket-categories.index');
    Route::get('teams', [TicketReferenceDataController::class, 'teams'])->name('teams.index');

    Route::prefix('tickets')->name('tickets.')->group(function () {
        Route::get('/', [TicketController::class, 'index'])->name('index');
        Route::post('/', [TicketController::class, 'store'])->middleware('throttle:60,1,ticket-store')->name('store');
        Route::get('{ticket}', [TicketController::class, 'show'])->name('show');
        Route::patch('{ticket}', [TicketWorkflowController::class, 'update'])->name('update');
        Route::get('{ticket}/timeline', [TicketActivityController::class, 'timeline'])->name('timeline');
        Route::post('{ticket}/comments', [TicketActivityController::class, 'comment'])->name('comments.store');
        Route::get('{ticket}/attachments', [TicketAttachmentController::class, 'index'])->name('attachments.index');
        Route::post('{ticket}/attachments', [TicketAttachmentController::class, 'store'])
            ->middleware('throttle:30,1,attachment-uploads')
            ->name('attachments.store');
        Route::get('{ticket}/attachments/{attachment}', [TicketAttachmentController::class, 'download'])
            ->middleware('throttle:120,1,attachment-downloads')
            ->name('attachments.download');
        Route::post('{ticket}/assign', [TicketWorkflowController::class, 'assign'])->name('assign');
        Route::post('{ticket}/claim', [TicketWorkflowController::class, 'claim'])->name('claim');
        Route::post('{ticket}/transitions', [TicketWorkflowController::class, 'transition'])->name('transitions.store');
    });

    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('{user}', [UserController::class, 'show'])->name('show');
        Route::patch('{user}', [UserController::class, 'update'])->name('update');
        Route::post('{user}/deactivate', [UserStatusController::class, 'deactivate'])->name('deactivate');
        Route::post('{user}/activate', [UserStatusController::class, 'activate'])->name('activate');
        Route::post('{user}/invitation', [UserInvitationController::class, 'store'])->name('invitation.store');
        Route::post('{user}/temporary-password', UserTemporaryPasswordController::class)
            ->middleware('throttle:10,1,user-password-reset')
            ->name('temporary-password.store');
        Route::get('{user}/activity', UserActivityController::class)->name('activity');
        Route::post('{user}/sessions/revoke', [UserSessionController::class, 'revokeAll'])->name('sessions.revoke');
    });
});
