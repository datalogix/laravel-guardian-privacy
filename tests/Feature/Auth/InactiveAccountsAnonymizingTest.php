<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Auth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianPrivacy\Actions\DeleteAccount;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Tests\Concerns\MigratesInactivityColumns;
use Datalogix\GuardianPrivacy\Tests\Concerns\RunsInactiveAccounts;
use Illuminate\Support\Facades\Event;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MigratesInactivityColumns::class, RunsInactiveAccounts::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->default()->plugin(PrivacyPlugin::make(
        inactiveAccounts: ['deleteAfterDays' => 365],
        deleteAccountUsing: fn (User $user) => $user->forceFill(['name' => 'Deleted user', 'email' => 'deleted-'.$user->getKey().'@example.com'])->save(),
    ))]);
});

beforeEach(function () {
    config(['mail.default' => 'array']);
});

test('the deletion of the fortress is used', function () {
    $user = $this->inactiveFor(400);
    $this->runInactiveAccounts();
    $this->travel(30)->days();

    $this->runInactiveAccounts();

    expect($user->fresh()->name)->toBe('Deleted user');
});

test('an anonymized account is not deleted again', function () {
    $user = $this->inactiveFor(400);
    $this->runInactiveAccounts();
    $this->travel(30)->days();
    Event::fake([AccountEventRecorded::class]);

    expect($this->runInactiveAccounts())->toBe(1);
    $this->travel(2)->years();

    expect($this->runInactiveAccounts())->toBe(0);
    expect($this->runInactiveAccounts())->toBe(0);
    expect($user->fresh()->anonymized_at)->not->toBeNull();
    Event::assertDispatchedTimes(AccountEventRecorded::class, 1);
    expect($this->warnedEmails())->toHaveCount(1);
});

test('an account anonymized on request is not deleted for being inactive', function () {
    $user = $this->inactiveFor(400);
    $this->actingAs($user);
    Guardian::markPasswordConfirmed();
    app(DeleteAccount::class)($user, ['confirmation' => $user->email]);

    expect($user->fresh()->anonymized_at)->not->toBeNull();
    expect($this->runInactiveAccounts())->toBe(0);
    expect($this->warnedEmails())->toBe([]);
});
