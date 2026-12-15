<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPrivacy\PrivacyPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(PrivacyPlugin::make())]);
});

test('both pages are on once the plugin is added', function () {
    expect(array_column(Guardian::getAuthenticatedPages(), 'page'))->toBe(['data-export', 'delete-account']);
    expect(PrivacyPlugin::get()->getDataExportUrl())->toBe(url('/account/export'));
    expect(PrivacyPlugin::get()->getDeleteAccountUrl())->toBe(url('/account/delete'));
    expect(array_column(Guardian::getAuthenticatedPages(), 'isDangerous'))->toBe([false, true]);
});

test('each page is turned off', function () {
    expect(PrivacyPlugin::for(Fortress::make()->basic()->plugin(PrivacyPlugin::make(dataExport: false)))->getDataExportUrl())->toBeNull();
    expect(PrivacyPlugin::for(Fortress::make()->basic()->plugin(PrivacyPlugin::make(deleteAccount: false)))->getDeleteAccountUrl())->toBeNull();
});

test('the data export is not queued while it is off', function () {
    expect(PrivacyPlugin::for(Fortress::make()->basic()->plugin(PrivacyPlugin::make(dataExportQueue: true)))->shouldQueueDataExport())->toBeTrue();
    expect(PrivacyPlugin::for(Fortress::make()->basic()->plugin(PrivacyPlugin::make(dataExportRouteAction: false, dataExportQueue: true)))->shouldQueueDataExport())->toBeFalse();
    expect(PrivacyPlugin::for(Fortress::make()->basic()->plugin(PrivacyPlugin::make(dataExport: false, dataExportQueue: true)))->shouldQueueDataExport())->toBeFalse();
});

test('the pages of the terms and the deletion are not limited', function () {
    expect(PrivacyPlugin::get()->getAcceptTermsFeature()->getMaxAttempts())->toBeFalse();
    expect(PrivacyPlugin::get()->getDeleteAccountFeature()->getMaxAttempts())->toBeFalse();
});

test('no document is served without terms', function () {
    expect(PrivacyPlugin::get()->getTermsDocumentFileUrl('terms-of-use'))->toBeNull();
});
