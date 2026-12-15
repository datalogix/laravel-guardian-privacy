<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Auth;

use Datalogix\Guardian\Actions\Register;
use Datalogix\Guardian\Fortress;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Tests\Concerns\MigratesTermsAcceptances;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MigratesTermsAcceptances::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->default()->plugin(PrivacyPlugin::make())]);
});

test('the terms are not asked for without their version', function () {
    $plugin = PrivacyPlugin::get();

    expect($plugin->hasTerms())->toBeFalse();
    expect($plugin->getAcceptTermsUrl())->toBeNull();
    expect(Register::rules())->not->toHaveKey('fields.terms');
    expect($plugin->needsToAcceptTerms($this->createUser()))->toBeFalse();
});
