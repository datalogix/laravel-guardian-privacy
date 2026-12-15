<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\BareGuard;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Support\Auth\InactiveAccounts;
use Datalogix\GuardianPrivacy\Tests\Concerns\MigratesInactivityColumns;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MigratesInactivityColumns::class);

defineEnvironment(function ($app) {
    $app['auth']->extend('bare', fn () => new BareGuard);
    $app['config']->set('auth.guards.bare', ['driver' => 'bare']);

    $this->withFortresses(fn (): array => [
        Fortress::make()->id('bare')->path('bare')->guard('bare')->passwordConfirmation()->plugin(PrivacyPlugin::make(inactiveAccounts: ['deleteAfterDays' => 365])),
        Fortress::make()->product()->default()->plugin(PrivacyPlugin::make(inactiveAccounts: ['deleteAfterDays' => 365])),
    ]);
});

test('a fortress without a provider does not keep the user', function () {
    expect(app(InactiveAccounts::class)->tracks($this->createUser()))->toBeTrue();
});
