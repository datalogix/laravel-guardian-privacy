<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Framework\Livewire\Pages;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianPrivacy\Framework\Livewire\Pages\AcceptTerms;
use Datalogix\GuardianPrivacy\Framework\Livewire\Pages\DataExport;
use Datalogix\GuardianPrivacy\Framework\Livewire\Pages\DeleteAccount;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Tests\Concerns\MigratesTermsAcceptances;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

uses(MigratesTermsAcceptances::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(PrivacyPlugin::make(acceptTerms: ['terms-of-use' => ['label' => 'Terms of use', 'version' => '1', 'url' => 'https://example.com/terms']]))]);
});

// A user from a provider other than Eloquent: the pages have no model to export, delete or keep terms for.
function loginWithoutAModel(): void
{
    test()->actingAs(new GenericUser(['id' => 1, 'name' => 'Jane', 'email' => 'jane@example.com']));
}

test('the pages do nothing', function () {
    loginWithoutAModel();

    foreach ([DataExport::class, DeleteAccount::class] as $page) {
        Livewire::test($page)->call('submit')->assertHasNoErrors()->assertNoRedirect();
    }
});

test('the terms are not kept', function () {
    $this->actingAs($this->createUser());
    $page = Livewire::test(AcceptTerms::class)->set('accepted.terms-of-use', true);

    loginWithoutAModel();

    $page->call('submit')->assertHasNoErrors()->assertNoRedirect();
    expect(DB::table('guardian_terms_acceptances')->count())->toBe(0);
});
