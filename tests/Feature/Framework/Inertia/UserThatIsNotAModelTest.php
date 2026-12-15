<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianPrivacy\Framework\Inertia\Controllers\AcceptTermsController;
use Datalogix\GuardianPrivacy\Framework\Inertia\Controllers\DataExportController;
use Datalogix\GuardianPrivacy\Framework\Inertia\Controllers\DeleteAccountController;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Tests\Concerns\MigratesTermsAcceptances;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MigratesTermsAcceptances::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->inertia()->basic()->default()->plugin(PrivacyPlugin::make(acceptTerms: ['terms-of-use' => ['label' => 'Terms of use', 'version' => '1', 'url' => 'https://example.com/terms']]))]);
});

// A user from a provider other than Eloquent: the pages have no model to export, delete or keep terms for.
beforeEach(function () {
    $this->actingAs(new GenericUser(['id' => 1, 'name' => 'Jane', 'email' => 'jane@example.com', 'password' => '']));
});

test('the terms page lets go', function () {
    $this->inertiaGet('/terms/accept')->assertRedirect(url('/'));
});

test('the pages do nothing', function () {
    foreach ([AcceptTermsController::class, DataExportController::class, DeleteAccountController::class] as $controller) {
        expect(app($controller)->submit(Request::create('/', 'POST'))->isRedirect())->toBeTrue();
    }
});
