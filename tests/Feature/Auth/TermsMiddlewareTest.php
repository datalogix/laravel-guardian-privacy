<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPrivacy\Http\Middleware\EnsureTermsAccepted;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Support\Auth\TermsAcceptances;
use Datalogix\GuardianPrivacy\Tests\Concerns\MigratesTermsAcceptances;
use Illuminate\Support\Facades\Route;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MigratesTermsAcceptances::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->product()->default()->emailVerification(isRequired: false)->plugin(PrivacyPlugin::make(acceptTerms: [
            'terms-of-use' => ['label' => 'Terms of use', 'version' => '2026-10', 'url' => 'https://example.com/terms'],
        ])),
        Fortress::make()->basic()->id('plain')->path('plain'),
    ]);
});

/**
 * A route of the application behind the middleware, answering with its path.
 */
function appRoute(string $path, string $middleware): string
{
    Route::middleware(['web', $middleware])->get($path, fn () => 'reached '.$path);

    return $path;
}

test('a guest goes through', function () {
    $this->get(appRoute('/app', PrivacyPlugin::get()->getTermsMiddleware()))->assertOk()->assertSee('reached /app');
});

test('a user who accepted the terms goes through', function () {
    $user = $this->createUser();
    app(TermsAcceptances::class)->accept(Guardian::getDefaultFortress(), $user, PrivacyPlugin::get()->getTermsDocuments());
    $this->actingAs($user);

    $this->get(appRoute('/app', PrivacyPlugin::get()->getTermsMiddleware()))->assertOk();
});

test('a fortress without the plugin asks nothing', function () {
    $this->actingAs($this->createUser());

    $this->get(appRoute('/app', EnsureTermsAccepted::class.':plain'))->assertOk();
});

test('without a fortress it asks for those of the current one', function () {
    $this->actingAs($this->createUser());

    $this->get(appRoute('/app', EnsureTermsAccepted::class))->assertRedirect(url('/terms/accept'));
});

test('the pages under the accept terms, data export and account deletion pages stay open', function (string $path) {
    $this->actingAs($this->createUser());

    $this->get(appRoute($path, PrivacyPlugin::get()->getTermsMiddleware()))->assertOk();
})->with(['/terms/accept/details', '/account/export/download', '/account/delete/confirm']);

test('a page only starting like them is not open', function () {
    $this->actingAs($this->createUser());

    $this->get(appRoute('/account/exports', PrivacyPlugin::get()->getTermsMiddleware()))->assertRedirect(url('/terms/accept'));
});
