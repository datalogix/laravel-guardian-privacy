<?php

namespace Datalogix\GuardianPrivacy\Tests\Tallkit;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Tests\Concerns\MigratesTermsAcceptances;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(MigratesTermsAcceptances::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->default()->emailVerification(isRequired: false)->plugin(PrivacyPlugin::make(acceptTerms: ['terms-of-use' => ['label' => 'Terms of use', 'version' => '2026-10', 'url' => 'https://example.com/terms']]))]);
});

function loginAndConfirm(): User
{
    $user = test()->createUser(['email' => 'me@example.com', 'email_verified_at' => now()]);
    test()->actingAs($user);
    Guardian::markPasswordConfirmed();

    return $user;
}

test('accept terms', function () {
    loginAndConfirm();

    $this->assertRendersInBothLanguages(fn () => $this->get('/terms/accept'), [
        'Accept the terms',
        'Please read and accept our terms to continue.',
        'Accept and continue',
        ['I have read and accept the :document', ['document' => 'Terms of use']],
    ]);

    $this->get('/terms/accept')
        ->assertSee('name="accepted[terms-of-use]"', false)
        ->assertSee('wire:model="accepted.terms-of-use"', false);
});

test('each document is shown and ticked on its own', function () {
    loginAndConfirm();
    PrivacyPlugin::get()->configure(acceptTerms: [
        'terms-of-use' => ['label' => 'Terms of use', 'version' => '1', 'content' => dirname(__DIR__).'/Fixtures/legal/terms-of-use.md'],
        'privacy-policy' => ['label' => 'Privacy policy', 'version' => '1', 'url' => 'https://example.com/privacy'],
        'contract' => ['label' => 'Contract', 'version' => '1', 'content' => dirname(__DIR__).'/Fixtures/legal/contract.pdf'],
    ]);

    $this->get('/terms/accept')->assertOk()
        ->assertSee('The rules of the house.')
        ->assertSee('name="accepted[terms-of-use]"', false)
        ->assertSee('href="https://example.com/privacy"', false)
        ->assertSee('src="'.url('/terms/accept/contract.pdf').'"', false)
        ->assertSee(__('Open the :document', ['document' => 'Contract']))
        ->assertSee('href="'.url('/logout').'"', false)
        ->assertSee('role="region"', false)
        ->assertSee('aria-label="Terms of use"', false)
        ->assertSee('<h2', false)
        ->assertDontSee('<h3', false);
});

test('registration asks to accept the terms', function () {
    $this->get('/register')->assertOk()->assertSee('name="fields.terms"', false)->assertSee('x-model="accepted"', false)->assertDontSee('wire:model="fields.terms"', false)->assertSee('href="https://example.com/terms"', false)->assertSee('Terms of use');
});

test('delete account', function () {
    loginAndConfirm();

    $this->assertRendersInBothLanguages(fn () => $this->get('/account/delete'), [
        'Delete account',
        ['Type :value to confirm', ['value' => 'me@example.com']],
    ]);
});

test('the warning of delete account is not announced', function () {
    loginAndConfirm();

    $this->get('/account/delete')->assertOk()
        ->assertSeeText(__('You will be logged out, and nobody will be able to log in to this account again.'))
        ->assertDontSee('role="alert"', false)
        ->assertSee('role="note"', false)
        ->assertSee('aria-live="off"', false);
});

test('data export', function () {
    loginAndConfirm();

    $this->assertRendersInBothLanguages(fn () => $this->get('/account/export'), [
        'Export your data',
        'Download my data',
    ]);
});

test('the slots are placed like those of the inertia pages', function () {
    loginAndConfirm();

    foreach (['accept-terms' => '/terms/accept', 'delete-account' => '/account/delete', 'data-export' => '/account/export'] as $page => $url) {
        Guardian::getCurrentOrDefaultFortress()
            ->slot("{$page}.before", 'before', livewire: fn () => '<p>slot: before</p>')
            ->slot("{$page}.after", 'after', livewire: fn () => '<p>slot: after</p>');

        $this->get($url)->assertOk()->assertSeeInOrder(['slot: before', 'type="submit"', 'slot: after'], false);
    }
});

test('accept terms links to log out under the after slot', function () {
    loginAndConfirm();
    Guardian::getCurrentOrDefaultFortress()->slot('accept-terms.after', 'after', livewire: fn () => '<p>slot: after</p>');

    $this->get('/terms/accept')->assertOk()->assertSeeInOrder(['type="submit"', 'slot: after', 'href="'.url('/logout').'"'], false);
});
