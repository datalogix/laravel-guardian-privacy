<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPrivacy\Jobs\PrepareDataExport;
use Datalogix\GuardianPrivacy\Notifications\DataExportReadyNotification;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->domains(['one.test', 'two.test'])->plugin(PrivacyPlugin::make(dataExportQueue: true))]);
});

beforeEach(function () {
    Notification::fake();
});

test('queued the link is on the domain of who asked', function () {
    Storage::fake();
    $user = $this->createUser();
    Guardian::setCurrentDomain('two.test');
    $job = new PrepareDataExport($user, 'default');
    $context = Context::dehydrate();

    // The worker has no host: the domain comes with the context of the job.
    Guardian::setCurrentDomain(null);
    Context::hydrate($context);
    app()->call($job->handle(...));

    Notification::assertSentTo($user, DataExportReadyNotification::class, fn (DataExportReadyNotification $notification) => parse_url($notification->url, PHP_URL_HOST) === 'two.test');
});
