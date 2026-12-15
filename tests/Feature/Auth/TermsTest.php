<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Auth;

use Datalogix\Guardian\Actions\Register;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Events\CollectingUserData;
use Datalogix\Guardian\Events\ForgettingUserData;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\FortressRegistry;
use Datalogix\Guardian\Framework\Livewire\Pages\Register as RegisterPage;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianPrivacy\Actions\AcceptTerms;
use Datalogix\GuardianPrivacy\Enums\PrivacyAccountEvent;
use Datalogix\GuardianPrivacy\Exceptions\AcceptTermsException;
use Datalogix\GuardianPrivacy\Exceptions\PrivacyConfigurationException;
use Datalogix\GuardianPrivacy\Exceptions\TermsChangedException;
use Datalogix\GuardianPrivacy\Framework\Livewire\Pages\AcceptTerms as AcceptTermsPage;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Support\Auth\TermsAcceptances;
use Datalogix\GuardianPrivacy\Tests\Concerns\MigratesTermsAcceptances;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

const TERMS_DOCUMENTS = [
    'terms-of-use' => ['label' => 'Terms of use', 'version' => '2026-10', 'content' => __DIR__.'/../../Fixtures/legal/terms-of-use.md'],
    'privacy-policy' => ['label' => 'Privacy policy', 'version' => '2026-10', 'url' => 'https://example.com/privacy'],
];

uses(MigratesTermsAcceptances::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->default()->emailVerification(isRequired: false)
        ->authenticatedRoutes('dashboard', fn () => Route::get('dashboard', fn () => 'the dashboard')->name('dashboard'))
        ->plugin(PrivacyPlugin::make(acceptTerms: TERMS_DOCUMENTS))]);
});

function accepted(User $user): User
{
    app(TermsAcceptances::class)->accept(Guardian::getDefaultFortress(), $user, PrivacyPlugin::get()->getTermsDocuments());
    app('session')->flush();

    return $user;
}

function newVersionOfTheTermsOfUse(): void
{
    PrivacyPlugin::get()->configure(acceptTerms: ['terms-of-use' => [...TERMS_DOCUMENTS['terms-of-use'], 'version' => '2026-11']] + TERMS_DOCUMENTS);
}

function registerWithFields(array $fields): void
{
    app(Register::class)([
        'name' => 'New User',
        'identifier' => 'new@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'fields' => $fields,
    ]);
}

test('the registration asks to accept them', function () {
    $slot = Guardian::getDefaultFortress()->getLivewireSlots('register.fields')[0];
    expect($slot('register'))->toContain('terms to accept: Terms of use,Privacy policy');
    expect(array_column(Guardian::getDefaultFortress()->getPageProps('register')['termsDocuments'], 'key'))->toBe(['terms-of-use', 'privacy-policy']);
});

test('registering keeps the acceptance', function () {
    Event::fake([AccountEventRecorded::class]);

    registerWithFields(['terms' => PrivacyPlugin::get()->getTermsVersionsValue()]);

    $user = User::where('email', 'new@example.com')->firstOrFail();
    $hash = 'sha256:'.hash('sha256', (string) file_get_contents(TERMS_DOCUMENTS['terms-of-use']['content']));
    expect(array_map(fn (array $row) => array_diff_key($row, ['accepted_at' => true]), app(TermsAcceptances::class)->list($user)))->toBe([
        ['document' => 'terms-of-use', 'version' => '2026-10', 'content_hash' => $hash, 'fortress_id' => 'product', 'ip_address' => '127.0.0.1'],
        ['document' => 'privacy-policy', 'version' => '2026-10', 'content_hash' => null, 'fortress_id' => 'product', 'ip_address' => '127.0.0.1'],
    ]);
    expect(PrivacyPlugin::get()->needsToAcceptTerms($user))->toBeFalse();
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->type === PrivacyAccountEvent::TermsAccepted
        && $event->details === ['documents' => ['terms-of-use' => '2026-10', 'privacy-policy' => '2026-10']]);
});

test('registering keeps only the versions shown', function (mixed $terms, string $error) {
    newVersionOfTheTermsOfUse();

    expect(fn () => registerWithFields(['terms' => $terms]))->toThrow(ValidationException::class, $error);

    expect(User::count())->toBe(0);
    expect(DB::table('guardian_terms_acceptances')->count())->toBe(0);
})->with([
    'the previous version' => ['{"terms-of-use":"2026-10","privacy-policy":"2026-10"}', 'The Terms of use changed while you were reading it.'],
    'a version missing' => ['{"terms-of-use":"2026-11"}', 'The Privacy policy changed while you were reading it.'],
    'only ticked' => [true, 'must be accepted'],
    'something else' => ['yes', 'must be accepted'],
]);

test('the livewire registration shows a new version to be accepted again', function () {
    $page = Livewire::test(RegisterPage::class)
        ->set(['name' => 'New User', 'identifier' => 'new@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!'])
        ->call('submit')
        ->assertHasErrors(['fields.terms'])
        ->set('fields.terms', PrivacyPlugin::get()->getTermsVersionsValue());
    newVersionOfTheTermsOfUse();

    $page->call('submit')->assertHasErrors(['fields.terms'])->assertSet('name', 'New User');
    $this->assertGuest();

    $page->set('fields.terms', PrivacyPlugin::get()->getTermsVersionsValue())
        ->set(['password' => 'Password123!', 'password_confirmation' => 'Password123!'])
        ->call('submit')->assertHasNoErrors();
    expect(app(TermsAcceptances::class)->list(User::firstOrFail())[0]['version'])->toBe('2026-11');
})->group('livewire');

test('a user who has not accepted them is sent to accept them on logging in', function () {
    $user = $this->createUser();

    expect(Guardian::getDefaultFortress()->findUnmetAuthenticatedRequirement($user))->toBe(['name' => 'accept-terms', 'url' => url('/terms/accept')]);
    expect(Guardian::getDefaultFortress()->findUnmetAuthenticatedRequirement(accepted($this->createUser())))->toBeNull();
});

test('each page sends them to accept them then back', function () {
    $this->actingAs($this->createUser());

    $this->get('/dashboard')->assertRedirect(url('/terms/accept'));
    $this->get('/terms/accept')->assertOk()->assertSee('guardian test page: accept-terms terms-of-use,privacy-policy');

    Livewire::test(AcceptTermsPage::class)
        ->assertSet('accepted', ['terms-of-use' => false, 'privacy-policy' => false])
        ->set('accepted.terms-of-use', true)
        ->set('accepted.privacy-policy', true)
        ->call('submit')
        ->assertRedirect(url('/dashboard'));

    $this->get('/dashboard')->assertOk()->assertSee('the dashboard');
})->group('livewire');

test('a new version is asked for while logged in', function () {
    $this->actingAs(accepted($this->createUser()));
    $this->get('/dashboard')->assertOk();

    newVersionOfTheTermsOfUse();

    $this->get('/dashboard')->assertRedirect(url('/terms/accept'));
});

test('only the documents with a new version are asked for again', function () {
    $user = accepted($this->createUser());
    newVersionOfTheTermsOfUse();

    expect(array_keys(PrivacyPlugin::get()->getPendingTermsDocuments($user)))->toBe(['terms-of-use']);
    $this->actingAs($user);
    expect(AcceptTerms::rules())->toBe([
        'accepted' => ['array'],
        'versions' => ['array'],
        'accepted.terms-of-use' => ['accepted'],
        'versions.terms-of-use' => ['required', 'string'],
    ]);

    app(AcceptTerms::class)($user, ['accepted' => ['terms-of-use' => true], 'versions' => ['terms-of-use' => '2026-11']]);

    expect(PrivacyPlugin::get()->needsToAcceptTerms($user))->toBeFalse();
    expect(array_column(app(TermsAcceptances::class)->list($user), 'version'))->toBe(['2026-10', '2026-10', '2026-11']);
});

test('a document changed while read is read again', function () {
    $user = $this->createUser();
    $shown = PrivacyPlugin::get()->getTermsVersions();
    newVersionOfTheTermsOfUse();

    expect(fn () => app(AcceptTerms::class)($user, ['accepted' => ['terms-of-use' => true, 'privacy-policy' => true], 'versions' => $shown]))
        ->toThrow(TermsChangedException::class);
});

test('the livewire page shows it again once changed', function () {
    $this->actingAs($this->createUser());
    $page = Livewire::test(AcceptTermsPage::class)->assertSet('versions', ['terms-of-use' => '2026-10', 'privacy-policy' => '2026-10']);
    newVersionOfTheTermsOfUse();

    $page->set('accepted.terms-of-use', true)->set('accepted.privacy-policy', true)->call('submit')->assertRedirect(url('/terms/accept'));
})->group('livewire');

test('the version and the content may come from the database', function () {
    Schema::create('legal_documents', function ($table) {
        $table->string('version');
        $table->text('body');
    });
    DB::table('legal_documents')->insert(['version' => 'v1', 'body' => 'Policy v1']);
    PrivacyPlugin::get()->configure(acceptTerms: ['policy' => [
        'version' => fn () => DB::table('legal_documents')->value('version'),
        'content' => fn () => DB::table('legal_documents')->value('body'),
    ]]);
    $user = accepted($this->createUser());

    DB::table('legal_documents')->update(['version' => 'v2', 'body' => 'Policy v2']);

    expect(array_keys(PrivacyPlugin::get()->getPendingTermsDocuments($user)))->toBe(['policy']);
    expect(PrivacyPlugin::get()->getTermsDocumentsArray()[0]['html'])->toContain('Policy v2');
    expect(app(TermsAcceptances::class)->list($user)[0]['content_hash'])->toBe('sha256:'.hash('sha256', 'Policy v1'));
});

test('a pdf is served to be shown inside the page', function () {
    PrivacyPlugin::get()->configure(acceptTerms: ['contract' => ['version' => '1', 'content' => __DIR__.'/../../Fixtures/legal/contract.pdf']] + TERMS_DOCUMENTS);

    $contract = PrivacyPlugin::get()->getTermsDocumentsArray()[0];

    expect($contract['pdf'])->toBe(url('/terms/accept/contract.pdf'));
    expect($contract['html'])->toBeNull();
    $this->get('/terms/accept/contract.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get('/terms/accept/terms-of-use.pdf')->assertNotFound();
    $this->get('/terms/accept/missing.pdf')->assertNotFound();
});

test('each document must be ticked', function () {
    $user = $this->createUser();

    try {
        app(AcceptTerms::class)($user, ['accepted' => ['terms-of-use' => true], 'versions' => PrivacyPlugin::get()->getTermsVersions()]);
        $this->fail('The privacy policy was not ticked.');
    } catch (AcceptTermsException $exception) {
        expect(array_keys($exception->errors()))->toBe(['accepted.privacy-policy']);
    }

    expect(PrivacyPlugin::get()->needsToAcceptTerms($user))->toBeTrue();
});

test('the attempts are rate limited with acceptTermsMaxAttempts', function () {
    expect(PrivacyPlugin::get()->getAcceptTermsFeature()->getMaxAttempts())->toBeFalse();
    PrivacyPlugin::get()->configure(acceptTermsMaxAttempts: 1);
    $user = $this->createUser();
    $data = ['accepted' => ['terms-of-use' => true], 'versions' => PrivacyPlugin::get()->getTermsVersions()];

    expect(fn () => app(AcceptTerms::class)($user, $data))->toThrow(AcceptTermsException::class);

    try {
        app(AcceptTerms::class)($user, ['accepted' => ['terms-of-use' => true, 'privacy-policy' => true]] + $data);
        $this->fail('The second attempt was not limited.');
    } catch (AcceptTermsException $exception) {
        expect(array_keys($exception->errors()))->toBe(['accepted.terms-of-use']);
        expect($exception->getMessage())->toStartWith('Too many attempts.');
    }

    expect(PrivacyPlugin::get()->needsToAcceptTerms($user))->toBeTrue();
});

test('accepting with nothing left to accept keeps nothing more', function () {
    PrivacyPlugin::get()->configure(acceptTermsMaxAttempts: 1);
    $user = accepted($this->createUser());

    app(AcceptTerms::class)($user);
    app(AcceptTerms::class)($user);

    expect(app(TermsAcceptances::class)->list($user))->toHaveCount(2);
});

test('the page shows the content or links each document', function () {
    $documents = PrivacyPlugin::get()->getTermsDocumentsArray();

    expect($documents[0]['html'])->toContain('<p>The rules of the house.</p>');
    expect($documents[0]['url'])->toBeNull();
    expect($documents[1]['html'])->toBeNull();
    expect($documents[1]['url'])->toBe('https://example.com/privacy');
});

test('the data export and the account deletion stay open', function () {
    $this->actingAs($this->createUser());
    Guardian::markPasswordConfirmed();

    $this->get('/account/export')->assertOk();
    $this->get('/account/delete')->assertOk();
});

test('the routes of the application ask for them with the middleware', function () {
    Route::middleware(['web', PrivacyPlugin::get()->getTermsMiddleware()])->get('/app', fn () => 'the app');
    $this->actingAs($this->createUser());

    $this->get('/app')->assertRedirect(url('/terms/accept'));
});

test('the page lets go whoever has nothing to accept', function () {
    $this->actingAs(accepted($this->createUser()));

    $this->get('/terms/accept')->assertRedirect();
});

test('the page asks to tick them', function () {
    $this->actingAs($this->createUser());

    Livewire::test(AcceptTermsPage::class)->set('accepted.terms-of-use', true)->call('submit')->assertHasErrors('accepted.privacy-policy');
})->group('livewire');

test('nothing is asked before the table is migrated', function () {
    Schema::drop('guardian_terms_acceptances');

    expect(PrivacyPlugin::get()->needsToAcceptTerms($this->createUser()))->toBeFalse();
});

test('a user known to have accepted them asks the database nothing', function () {
    $user = $this->createUser();
    app(TermsAcceptances::class)->accept(Guardian::getDefaultFortress(), $user, PrivacyPlugin::get()->getTermsDocuments());
    $this->actingAs($user);
    request()->setLaravelSession(session()->driver());
    PrivacyPlugin::get()->needsToAcceptTerms($user);
    app()->forgetScopedInstances();
    DB::enableQueryLog();

    expect(PrivacyPlugin::get()->needsToAcceptTerms($user))->toBeFalse();
    expect(DB::getQueryLog())->toBe([]);
});

test('the browser that accepted is kept as valid text', function () {
    request()->headers->set('User-Agent', "Browser \xB1\x31");

    app(TermsAcceptances::class)->accept(Guardian::getDefaultFortress(), $this->createUser(), PrivacyPlugin::get()->getTermsDocuments());

    expect(mb_check_encoding(DB::table('guardian_terms_acceptances')->value('user_agent'), 'UTF-8'))->toBeTrue();
});

test('turned off they are no longer asked for', function () {
    PrivacyPlugin::get()->configure(acceptTerms: false);

    expect(PrivacyPlugin::get()->hasTerms())->toBeFalse();
    expect(Register::rules())->not->toHaveKey('fields.terms');
});

test('the data export gets them and deleting the user forgets them', function () {
    $user = accepted($this->createUser());

    event($collecting = new CollectingUserData(Guardian::getDefaultFortress(), $user));
    expect(array_column($collecting->sections()['terms_acceptances'], 'document'))->toBe(['terms-of-use', 'privacy-policy']);

    event(new ForgettingUserData($user));
    expect(DB::table('guardian_terms_acceptances')->count())->toBe(0);
});

test('each document needs a version and something to show', function (array $document, string $problem, string $key = 'terms') {
    $registry = new FortressRegistry;
    $registry->register(Fortress::make()->id('default')->default()->product()->plugin(PrivacyPlugin::make(acceptTerms: [$key => $document])));

    expect(fn () => $registry->validate())->toThrow(PrivacyConfigurationException::class, $problem);
})->with([
    'no version' => [['label' => 'Terms', 'url' => '/terms'], 'has no version'],
    'nothing to show' => [['version' => '1'], 'has neither content nor URL'],
    'a missing file' => [['version' => '1', 'content' => '/missing/terms.md'], 'which is not a file'],
    'a key too long' => [['version' => '1', 'url' => '/terms'], 'has a key longer than 64 characters', str_repeat('t', 65)],
    'a version too long' => [['version' => str_repeat('1', 65), 'url' => '/terms'], 'has a version longer than 64 characters'],
]);

test('a key and a version of 64 characters fit their columns', function () {
    $registry = new FortressRegistry;
    $registry->register(Fortress::make()->id('default')->default()->product()->plugin(PrivacyPlugin::make(acceptTerms: [
        str_repeat('t', 64) => ['version' => str_repeat('1', 64), 'url' => '/terms'],
    ])));

    expect(fn () => $registry->validate())->not->toThrow(PrivacyConfigurationException::class);
});
