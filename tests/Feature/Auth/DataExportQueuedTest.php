<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianPrivacy\Actions\ExportUserData;
use Datalogix\GuardianPrivacy\Framework\Livewire\Pages\DataExport as DataExportPage;
use Datalogix\GuardianPrivacy\Jobs\PrepareDataExport;
use Datalogix\GuardianPrivacy\Notifications\DataExportReadyNotification;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Tests\Concerns\LogsInToExportData;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(LogsInToExportData::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(PrivacyPlugin::make(dataExportQueue: true))]);
});

beforeEach(function () {
    Notification::fake();
});

test('queued it e-mails a link only its owner opens', function () {
    $this->freezeTime();

    Storage::fake();
    $user = $this->loggedInAndConfirmed();

    expect(app(ExportUserData::class)($user))->toBeNull();

    $url = null;
    Notification::assertSentTo($user, DataExportReadyNotification::class, function (DataExportReadyNotification $notification) use (&$url): true {
        $url = $notification->url;

        return true;
    });

    $this->get($url)->assertOk()->assertDownload('account-data-'.now()->format('Y-m-d').'.json');

    $this->flushSession();
    $this->actingAs($this->createUser());
    $this->get($url)->assertNotFound();
});

test('queued the link survives a key rotation', function () {
    Storage::fake();
    $user = $this->loggedInAndConfirmed();
    app(ExportUserData::class)($user);
    $url = null;
    Notification::assertSentTo($user, DataExportReadyNotification::class, function (DataExportReadyNotification $notification) use (&$url): true {
        $url = $notification->url;

        return true;
    });

    config(['app.previous_keys' => [config('app.key')], 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);

    $this->get($url)->assertOk()->assertDownload();

    $user->delete();
    expect(Storage::allFiles('guardian/exports'))->toHaveCount(0);
});

test('queued it keeps the language and the queue of who asked', function () {
    Storage::fake();
    config(['guardian.queues.mail.queue' => 'mail']);
    $user = $this->loggedInAndConfirmed();
    app()->setLocale('pt_BR');
    $job = new PrepareDataExport($user, 'default');

    app()->setLocale('en');
    app()->call($job->handle(...));

    expect($job->queue)->toBe('mail');
    Notification::assertSentTo($user, DataExportReadyNotification::class, fn (DataExportReadyNotification $notification) => $notification->locale === 'pt_BR');
});

test('the job of a fortress removed meanwhile does nothing', function () {
    Storage::fake();
    $user = $this->createUser();

    app()->call([new PrepareDataExport($user, 'removed'), 'handle']);

    Notification::assertNothingSent();
    expect(Storage::allFiles('guardian/exports'))->toHaveCount(0);
});

test('queued files go with the account', function () {
    Storage::fake();
    $user = $this->loggedInAndConfirmed();
    app(ExportUserData::class)($user);
    $other = $this->createUser();
    app()->call([new PrepareDataExport($other, 'default'), 'handle']);

    $user->delete();

    expect(Storage::allFiles('guardian/exports'))->toHaveCount(1);
});

test('queued files are pruned once their link expires', function () {
    Storage::fake();
    app(ExportUserData::class)($this->loggedInAndConfirmed());
    expect(Storage::allFiles('guardian/exports'))->toHaveCount(1);

    $this->travel(25)->hours();
    $this->artisan('guardian:prune')->assertSuccessful();

    expect(Storage::allFiles('guardian/exports'))->toHaveCount(0);
    expect(Storage::directories('guardian/exports'))->toHaveCount(0);
});

test('the days given to guardian prune take the place of the hours of the link', function () {
    Storage::fake();
    app(ExportUserData::class)($this->loggedInAndConfirmed());

    $this->travel(25)->hours();
    $this->artisan('guardian:prune', ['--days' => ['data-exports=2']])->assertSuccessful();

    expect(Storage::allFiles('guardian/exports'))->toHaveCount(1);
});

test('the job of an account no longer let in does nothing', function () {
    Storage::fake();
    $user = $this->createUser(['can_access' => false]);

    app()->call([new PrepareDataExport($user, 'default'), 'handle']);

    Notification::assertNothingSent();
    expect(Storage::allFiles('guardian/exports'))->toHaveCount(0);
});

test('the application can bind its own ready notification', function () {
    Storage::fake();
    $custom = new class('', 0) extends DataExportReadyNotification {};
    $this->app->bind(DataExportReadyNotification::class, fn ($app, array $parameters) => new ($custom::class)(...$parameters));
    $user = $this->createUser();

    app()->call([new PrepareDataExport($user, 'default'), 'handle']);

    Notification::assertSentTo($user, $custom::class);
});

test('queued the livewire page tells the e-mail is on its way', function () {
    Storage::fake();
    $user = $this->loggedInAndConfirmed();

    Livewire::test(DataExportPage::class)->call('submit')->assertHasNoErrors()->assertNoRedirect();

    Notification::assertSentTo($user, DataExportReadyNotification::class);
    expect(session('status'))->toBe('We are preparing your data. You will get an e-mail with a link to download it.');
    expect(session('status_type'))->toBe('success');
})->group('livewire');
