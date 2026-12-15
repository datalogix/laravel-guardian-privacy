<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianPrivacy\Framework\Inertia\Controllers\DeleteAccountController;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->inertia()->basic()->plugin(PrivacyPlugin::make())->default()]);
});

it('renders the page', function () {
    $this->actingAs($this->createUser(['email' => 'me@example.com']));
    Guardian::markPasswordConfirmed();

    $this->assertInertiaPage($this->inertiaGet('/account/delete'), 'Guardian/DeleteAccount', [
        'confirmationValue' => 'me@example.com',
        'endpoints.submit' => url('/account/delete'),
    ]);
});

test('submit deletes the account', function () {
    Notification::fake();
    $user = $this->createUser(['email' => 'me@example.com']);
    $this->actingAs($user);
    Guardian::markPasswordConfirmed();

    $this->inertiaPost('/account/delete', ['confirmation' => 'me@example.com'])->assertRedirect(url('/login'));

    expect(User::find($user->getKey()))->toBeNull();
    $this->assertGuest();
});

test('submit asks for the password again once it expired meanwhile', function () {
    $user = $this->createUser(['email' => 'me@example.com']);
    $this->actingAs($user);

    $response = app(DeleteAccountController::class)->submit(Request::create('/account/delete', 'POST', ['confirmation' => 'me@example.com']));

    expect($response->getTargetUrl())->toBe(url('/confirm-password'));
    expect(session('url.intended'))->toBe(url('/account/delete'));
    expect($user->fresh())->not->toBeNull();
});
