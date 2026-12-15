<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Auth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Events\LoggingOut;
use Datalogix\Guardian\Events\RevokingAccess;
use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianPrivacy\Actions\DeleteAccount;
use Datalogix\GuardianPrivacy\Enums\PrivacyAccountEvent;
use Datalogix\GuardianPrivacy\Events\AccountDeleted;
use Datalogix\GuardianPrivacy\Events\AccountDeleting;
use Datalogix\GuardianPrivacy\Exceptions\DeleteAccountException;
use Datalogix\GuardianPrivacy\Framework\Livewire\Pages\DeleteAccount as DeleteAccountPage;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Tests\Concerns\LogsInToDeleteTheAccount;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(LogsInToDeleteTheAccount::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(PrivacyPlugin::make())]);
});

beforeEach(function () {
    Notification::fake();
});

test('typing the login deletes the account logs out and forgets it', function () {
    Event::fake([AccountDeleting::class, AccountDeleted::class, AccountEventRecorded::class]);
    $user = $this->loggedInAndConfirmed();

    app(DeleteAccount::class)($user, ['confirmation' => 'ME@example.com']);

    expect(User::find($user->getKey()))->toBeNull();
    $this->assertGuest();
    Event::assertDispatched(AccountDeleting::class);
    Event::assertDispatched(AccountDeleted::class, fn (AccountDeleted $event) => $event->user->is($user));
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->type === PrivacyAccountEvent::AccountDeleted && $event->mailTo === 'me@example.com');
});

test('a user without an e-mail still gets the event dispatched', function () {
    Event::fake([AccountEventRecorded::class]);
    $user = $this->createUser(['email' => '', 'username' => 'jane']);
    $this->actingAs($user);
    Guardian::markPasswordConfirmed();

    app(DeleteAccount::class)($user, ['confirmation' => '']);

    // Whoever tells the user, by e-mail or another way, listens to it.
    Event::assertDispatched(AccountEventRecorded::class, fn ($event) => $event->type === PrivacyAccountEvent::AccountDeleted && $event->mailTo === null);
});

test('logging out first does not bring the user back', function () {
    $user = $this->loggedInAndConfirmed();

    app(DeleteAccount::class)($user, ['confirmation' => 'me@example.com']);

    expect(User::query()->whereKey($user->getKey())->count())->toBe(0);
});

test('a deletion that fails keeps the user logged in', function () {
    PrivacyPlugin::get()->configure(deleteAccountUsing: fn () => throw new \RuntimeException('Kept by the application.'));
    $user = $this->loggedInAndConfirmed();

    try {
        app(DeleteAccount::class)($user, ['confirmation' => 'me@example.com']);
    } catch (\RuntimeException) {
    }

    expect(User::find($user->getKey()))->not->toBeNull();
    $this->assertAuthenticatedAs($user);
});

test('what a listener deleted comes back when the deletion fails', function () {
    PrivacyPlugin::get()->configure(deleteAccountUsing: fn () => throw new \RuntimeException('Kept by the application.'));
    $user = $this->loggedInAndConfirmed();
    $other = $this->createUser();
    Event::listen(AccountDeleting::class, fn () => $other->delete());

    try {
        app(DeleteAccount::class)($user, ['confirmation' => 'me@example.com']);
    } catch (\RuntimeException) {
    }

    expect(User::find($other->getKey()))->not->toBeNull();
});

test('something else typed deletes nothing', function () {
    $user = $this->loggedInAndConfirmed();

    $this->expectException(DeleteAccountException::class);

    try {
        app(DeleteAccount::class)($user, ['confirmation' => 'someone@example.com']);
    } finally {
        expect(User::find($user->getKey()))->not->toBeNull();
        $this->assertAuthenticatedAs($user);
    }
});

test('the attempts are not limited unless given a limit', function () {
    $user = $this->loggedInAndConfirmed();

    expect(PrivacyPlugin::get()->getDeleteAccountFeature()->getMaxAttempts())->toBeFalse();

    for ($i = 0; $i < 3; $i++) {
        expect(fn () => app(DeleteAccount::class)($user, ['confirmation' => 'someone@example.com']))->toThrow(DeleteAccountException::class, 'What you typed does not match.');
    }
});

it('is rate limited with deleteAccountMaxAttempts', function () {
    PrivacyPlugin::get()->configure(deleteAccountMaxAttempts: 2);
    $user = $this->loggedInAndConfirmed();

    for ($i = 0; $i < 2; $i++) {
        expect(fn () => app(DeleteAccount::class)($user, ['confirmation' => 'someone@example.com']))->toThrow(DeleteAccountException::class, 'What you typed does not match.');
    }

    $this->expectRateLimited(DeleteAccountException::class);

    try {
        app(DeleteAccount::class)($user, ['confirmation' => 'me@example.com']);
    } finally {
        expect(User::find($user->getKey()))->not->toBeNull();
    }
});

it('needs the password confirmed first', function () {
    $user = $this->createUser();
    $this->actingAs($user);

    expect(fn () => app(DeleteAccount::class)($user, ['confirmation' => $user->email]))
        ->toThrow(PasswordConfirmationException::class);
});

test('a deleted user revokes nothing left', function () {
    Event::fake([RevokingAccess::class]);
    $user = $this->loggedInAndConfirmed();

    app(DeleteAccount::class)($user, ['confirmation' => 'me@example.com']);

    Event::assertNotDispatched(RevokingAccess::class);
});

test('the session of this browser is ended like on logging out', function () {
    Event::fake([LoggingOut::class]);
    $user = $this->loggedInAndConfirmed();

    app(DeleteAccount::class)($user, ['confirmation' => 'me@example.com']);

    Event::assertDispatched(LoggingOut::class, fn (LoggingOut $event) => $event->user->is($user));
    $this->assertGuest();
});

test('the livewire page deletes and sends to the login', function () {
    $user = $this->loggedInAndConfirmed();

    Livewire::test(DeleteAccountPage::class)
        ->set('confirmation', 'me@example.com')
        ->call('submit')
        ->assertRedirect(url('/login'));

    expect(User::find($user->getKey()))->toBeNull();
})->group('livewire');

test('the livewire page sends to the password confirmation', function () {
    $this->actingAs($this->createUser());

    Livewire::test(DeleteAccountPage::class)
        ->set('confirmation', 'whatever')
        ->call('submit')
        ->assertRedirect(url('/confirm-password'));
})->group('livewire');

test('the page asks for the password first', function () {
    $this->actingAs($this->createUser(['email_verified_at' => now()]));

    $this->get('/account/delete')->assertRedirect(url('/confirm-password'));

    Guardian::markPasswordConfirmed();
    $this->get('/account/delete')->assertOk();
});
