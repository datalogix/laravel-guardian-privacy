<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Tests\Concerns\MigratesInactivityColumns;
use Datalogix\GuardianPrivacy\Tests\Concerns\RunsInactiveAccounts;
use RuntimeException;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MigratesInactivityColumns::class, RunsInactiveAccounts::class);

defineEnvironment(function () {
    $failing = fn (string $id) => Fortress::make()->basic()->id($id)->path($id)->plugin(PrivacyPlugin::make(
        inactiveAccounts: ['deleteAfterDays' => 365],
        deleteAccountUsing: fn () => throw new RuntimeException("The deletion of {$id} failed."),
    ));

    $this->withFortresses(fn (): array => [
        $failing('first'),
        $failing('second'),
        Fortress::make()->basic()->default()->plugin(PrivacyPlugin::make(inactiveAccounts: ['deleteAfterDays' => 365])),
    ]);
});

test('a fortress that fails does not keep the others', function () {
    $user = $this->inactiveFor(400, ['inactivity_warned_at' => now()->subDays(31)]);

    $this->artisan('guardian:prune')->expectsOutputToContain('The deletion of first failed.')->assertFailed();

    expect(User::find($user->getKey()))->toBeNull();
});
