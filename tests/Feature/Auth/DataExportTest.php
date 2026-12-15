<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Auth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianPrivacy\Actions\ExportUserData;
use Datalogix\GuardianPrivacy\Enums\PrivacyAccountEvent;
use Datalogix\GuardianPrivacy\Exceptions\DataExportException;
use Datalogix\GuardianPrivacy\Framework\Livewire\Pages\DataExport as DataExportPage;
use Datalogix\GuardianPrivacy\Jobs\PrepareDataExport;
use Datalogix\GuardianPrivacy\Notifications\DataExportReadyNotification;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Support\Auth\DataExportFiles;
use Datalogix\GuardianPrivacy\Tests\Concerns\LogsInToExportData;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(LogsInToExportData::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)
        ->plugin(PrivacyPlugin::make(dataExportUsing: fn (User $user) => ['preferences' => ['theme' => 'dark']]))]);
});

beforeEach(function () {
    Notification::fake();
});

it('gives the collected data with the sections of the fortress', function () {
    $data = app(ExportUserData::class)($this->loggedInAndConfirmed());

    expect($data['account']['email'])->toBe('jane@example.com');
    expect($data['preferences'])->toBe(['theme' => 'dark']);
});

it('is recorded once', function () {
    $user = $this->loggedInAndConfirmed();
    Event::fake([AccountEventRecorded::class]);

    app(ExportUserData::class)($user);

    Event::assertDispatchedTimes(AccountEventRecorded::class, 1);
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->type === PrivacyAccountEvent::DataExported && $event->user->is($user) && $event->mailTo === null);
});

it('needs the password confirmed first', function () {
    $user = $this->createUser();
    $this->actingAs($user);

    expect(fn () => app(ExportUserData::class)($user))->toThrow(PasswordConfirmationException::class);
});

it('is rate limited', function () {
    $user = $this->loggedInAndConfirmed();

    for ($i = 0; $i < PrivacyPlugin::get()->getDataExportFeature()->getMaxAttempts(); $i++) {
        app(ExportUserData::class)($user);
    }

    $this->expectRateLimited(DataExportException::class);

    app(ExportUserData::class)($user);
});

test('the livewire page tells the limit reached', function () {
    // The page stays: the status is shown at once, not flashed for the next page.
    $this->loggedInAndConfirmed();
    $page = Livewire::test(DataExportPage::class);

    for ($i = 0; $i <= PrivacyPlugin::get()->getDataExportFeature()->getMaxAttempts(); $i++) {
        $page->call('submit');
    }

    expect(session('status'))->toStartWith('Too many');
    expect(session('status_type'))->toBe('danger');
})->group('livewire');

test('the livewire page downloads the file', function () {
    $this->freezeTime();

    $this->loggedInAndConfirmed();

    Livewire::test(DataExportPage::class)
        ->call('submit')
        ->assertFileDownloaded('account-data-'.now()->format('Y-m-d').'.json');
})->group('livewire');

test('the livewire page sends to the password confirmation', function () {
    $this->actingAs($this->createUser());

    Livewire::test(DataExportPage::class)->call('submit')->assertRedirect(url('/confirm-password'));
})->group('livewire');

test('the page asks for the password first', function () {
    $this->actingAs($this->createUser());

    $this->get('/account/export')->assertRedirect(url('/confirm-password'));

    Guardian::markPasswordConfirmed();
    $this->get('/account/export')->assertOk();
});

test('the job of an account deleted meanwhile is dropped', function () {
    expect((new PrepareDataExport($this->createUser(), 'default'))->deleteWhenMissingModels)->toBeTrue();
});

test('the ready e-mail links to the file', function () {
    $mail = (new DataExportReadyNotification('https://example.com/export', 24))->toMail($this->createUser());

    expect($mail->subject)->toBe('Your account data is ready');
    expect($mail->actionUrl)->toBe('https://example.com/export');
});

test('an id that is not one of a file finds nothing', function () {
    expect(app(DataExportFiles::class)->find($this->createUser(), '../../secrets'))->toBeNull();
});
