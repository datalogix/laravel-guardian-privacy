<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Support\Auth\TermsAcceptances;
use Datalogix\GuardianPrivacy\Tests\Concerns\MigratesTermsAcceptances;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MigratesTermsAcceptances::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->inertia()->product()->default()->emailVerification(isRequired: false)
        ->plugin(PrivacyPlugin::make(acceptTerms: [
            'terms-of-use' => ['label' => 'Terms of use', 'version' => '2026-10', 'content' => fn () => '**The rules** of the house.'],
            'privacy-policy' => ['label' => 'Privacy policy', 'version' => '2026-10', 'url' => 'https://example.com/privacy'],
        ]))]);
});

test('the registration gets the terms and their component', function () {
    $page = $this->inertiaGet('/register');

    $this->assertInertiaPage($page, 'Guardian/Register', ['fields' => ['terms' => null], 'termsDocuments.1.url' => 'https://example.com/privacy', 'termsVersions' => '{"terms-of-use":"2026-10","privacy-policy":"2026-10"}']);
    expect($page->json('props.slots')['register.fields'])->toBe(['TermsAcceptance']);
});

test('registering sends back the versions shown', function () {
    $data = ['name' => 'New User', 'identifier' => 'new@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!'];

    $this->inertiaPost('/register', [...$data, 'fields' => ['terms' => '{"terms-of-use":"2026-09","privacy-policy":"2026-10"}']])
        ->assertSessionHasErrors(['fields.terms' => 'The Terms of use changed while you were reading it. Please read it again.']);
    $this->assertGuest();

    $this->inertiaPost('/register', [...$data, 'fields' => ['terms' => PrivacyPlugin::get()->getTermsVersionsValue()]])->assertSessionHasNoErrors();
    $this->assertAuthenticated();
});

test('the page links the terms and accepts them', function () {
    $user = $this->createUser();
    $this->actingAs($user);

    $this->assertInertiaPage($this->inertiaGet('/terms/accept'), 'Guardian/AcceptTerms', [
        'documents.0.key' => 'terms-of-use',
        'documents.0.html' => "<p><strong>The rules</strong> of the house.</p>\n",
        'documents.1.url' => 'https://example.com/privacy',
        'endpoints.submit' => url('/terms/accept'),
    ]);

    $versions = ['terms-of-use' => '2026-10', 'privacy-policy' => '2026-10'];
    $this->inertiaPost('/terms/accept', ['accepted' => ['terms-of-use' => true], 'versions' => $versions])->assertSessionHasErrors('accepted.privacy-policy');
    $this->inertiaPost('/terms/accept', ['accepted' => ['terms-of-use' => true, 'privacy-policy' => true], 'versions' => $versions])->assertRedirect();

    expect(PrivacyPlugin::get()->needsToAcceptTerms($user))->toBeFalse();
    expect(app(TermsAcceptances::class)->list($user))->toHaveCount(2);
});
