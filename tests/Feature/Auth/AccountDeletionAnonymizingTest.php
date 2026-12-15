<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Auth;

use Datalogix\Guardian\Events\ForgettingUserData;
use Datalogix\Guardian\Events\RevokingAccess;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianPrivacy\Actions\DeleteAccount;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Tests\Concerns\LogsInToDeleteTheAccount;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(LogsInToDeleteTheAccount::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(PrivacyPlugin::make(deleteAccountUsing: fn (User $user) => $user->forceFill(['name' => 'Deleted user', 'email' => 'deleted-'.$user->getKey().'@example.com'])->save()))]);
});

beforeEach(function () {
    Notification::fake();
});

function anonymized(): void
{
    $user = test()->createUser(['email' => 'me@example.com']);
    test()->actingAs($user);
    Guardian::markPasswordConfirmed();
    Event::fake([ForgettingUserData::class]);

    app(DeleteAccount::class)($user, ['confirmation' => 'me@example.com']);
}

test('the fortress chooses how to delete', function () {
    $user = $this->loggedInAndConfirmed();

    app(DeleteAccount::class)($user, ['confirmation' => 'me@example.com']);

    expect(User::find($user->getKey())->name)->toBe('Deleted user');
});

test('an anonymized user is no longer remembered by other browsers', function () {
    $user = $this->loggedInAndConfirmed();

    app(DeleteAccount::class)($user, ['confirmation' => 'me@example.com']);

    expect(User::find($user->getKey())->remember_token)->toBeNull();
});

test('the other browsers of an anonymized user are logged out', function () {
    $user = $this->loggedInAndConfirmed();
    $hash = $user->password;

    app(DeleteAccount::class)($user, ['confirmation' => 'me@example.com']);

    // AuthenticateSession logs out a session whose password hash changed.
    expect(User::find($user->getKey())->password)->not->toBe($hash);
});

test('every session of an anonymized user is revoked this one too', function () {
    $revoked = [];
    Event::listen(RevokingAccess::class, function (RevokingAccess $event) use (&$revoked) {
        $revoked[] = [$event->user->getKey(), $event->everywhere];
    });
    $user = $this->loggedInAndConfirmed();

    app(DeleteAccount::class)($user, ['confirmation' => 'me@example.com']);

    expect($revoked)->toBe([[$user->getKey(), true]]);
});

test('an anonymized user is forgotten too', function () {
    anonymized();

    Event::assertDispatched(ForgettingUserData::class, fn (ForgettingUserData $event) => $event->user->email === 'deleted-'.$event->user->getKey().'@example.com' && ! $event->secretsOnly);
});

test('nothing is forgotten when forgetting deleted users is off', function () {
    config(['guardian.forget_deleted_users' => false]);

    anonymized();

    Event::assertNotDispatched(ForgettingUserData::class);
});
