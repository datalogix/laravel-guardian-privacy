<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPrivacy\Framework\Inertia\Controllers\DataExportController;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->inertia()->basic()->plugin(PrivacyPlugin::make())->default()]);
});

it('renders the page', function () {
    $this->actingAs($this->createUser());
    Guardian::markPasswordConfirmed();

    $this->assertInertiaPage($this->inertiaGet('/account/export'), 'Guardian/DataExport', [
        'queued' => false,
        'endpoints.submit' => url('/account/export'),
    ]);
});

test('a plain form post downloads the file', function () {
    $this->freezeTime();

    Notification::fake();
    $this->actingAs($this->createUser());
    Guardian::markPasswordConfirmed();

    $this->post('/account/export')->assertOk()->assertDownload('account-data-'.now()->format('Y-m-d').'.json');
});

test('submit asks for the password again once it expired meanwhile', function () {
    $this->actingAs($this->createUser());

    $response = app(DataExportController::class)->submit(Request::create('/account/export', 'POST'));

    expect($response->getTargetUrl())->toBe(url('/confirm-password'));
    expect(session('url.intended'))->toBe(url('/account/export'));
});
