<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Tests\Concerns\MigratesInactivityColumns;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MigratesInactivityColumns::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->default()->plugin(PrivacyPlugin::make())]);
});

test('accounts are kept by default', function () {
    expect(PrivacyPlugin::get()->deletesInactiveAccounts())->toBeFalse();
    $this->artisan('guardian:inactive-accounts')->expectsOutputToContain('No fortress deletes inactive accounts.');
});
