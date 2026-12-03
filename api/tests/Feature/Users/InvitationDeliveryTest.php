<?php

/*
 * Suivi de l'envoi de l'e-mail d'invitation : l'administrateur sait si l'e-mail est parti,
 * en attente (aucun worker ?) ou en échec (SMTP mal configuré), au lieu d'un échec silencieux.
 */

use App\Actions\Users\InviteUser;
use App\Data\Users\InviteUserData;
use App\Enums\Role;
use App\Listeners\Users\MarkInvitationMailed;
use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\UserInvitationNotification;
use App\Support\ProductionReadiness;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Notification;

/** Invitation par e-mail (avant US-0.10) : les liens déjà envoyés restent suivis. */
function inviteAwa(): User
{
    $actor = User::query()->role('admin')->firstOrFail();

    return app(InviteUser::class)->handle($actor, new InviteUserData('Awa Diallo', 'a.diallo', 'awa@proco.test', Role::Agent));
}

it('marque l\'invitation « en attente d\'envoi » tant que la file ne l\'a pas traitée', function () {
    signedInAdmin();
    Notification::fake();

    $user = inviteAwa();

    $this->getJson("/v1/users/{$user->ulid}")
        ->assertOk()
        ->assertJsonPath('data.invitation.mail_status', 'queued')
        ->assertJsonPath('data.invitation.mailed_at', null);
});

it('marque l\'invitation « envoyée » une fois l\'e-mail remis au transport', function () {
    signedInAdmin();

    $user = inviteAwa(); // file synchrone en test : l'e-mail est traité immédiatement (transport « array »)

    $invitation = UserInvitation::query()->where('user_id', $user->id)->sole();
    expect($invitation->mail_status)->toBe('sent')
        ->and($invitation->mailed_at)->not->toBeNull();

    $this->getJson("/v1/users/{$user->ulid}")->assertJsonPath('data.invitation.mail_status', 'sent');
});

it('marque l\'invitation « en échec » si l\'envoi échoue définitivement, sans détail technique exposé', function () {
    signedInAdmin();
    Notification::fake();
    $user = inviteAwa();
    $invitation = UserInvitation::query()->where('user_id', $user->id)->sole();

    (new UserInvitationNotification('jeton', now()->addDay(), $invitation->id))
        ->failed(new RuntimeException('Connection could not be established with host smtp.secret.local'));

    $this->getJson("/v1/users/{$user->ulid}")
        ->assertJsonPath('data.invitation.mail_status', 'failed')
        ->assertJsonMissing(['smtp.secret.local']);
});

it('n\'expose aucune information d\'invitation pour un compte activé', function () {
    signedInAdmin();
    $active = userWithRole('agent');

    $this->getJson("/v1/users/{$active->ulid}")->assertJsonPath('data.invitation', null);
});

it('🛡️ refuse en production un transport d\'e-mail qui n\'envoie rien', function (string $mailer) {
    config(['mail.default' => $mailer]);

    expect(implode(' ', app(ProductionReadiness::class)->violations()))->toContain('MAIL_MAILER');
})->with(['log', 'array']);

it('⚡ le suivi ne fait jamais échouer la livraison (notification mise en file avant l\'ajout du suivi)', function () {
    // Notification désérialisée sans la propriété $invitationId (job ancien).
    $legacy = (new ReflectionClass(UserInvitationNotification::class))->newInstanceWithoutConstructor();
    $event = new NotificationSent(userWithRole('agent'), $legacy, 'mail');

    expect(fn () => (new MarkInvitationMailed)->handle($event))->not->toThrow(Throwable::class)
        ->and(fn () => $legacy->failed(new RuntimeException('x')))->not->toThrow(Throwable::class);
});
