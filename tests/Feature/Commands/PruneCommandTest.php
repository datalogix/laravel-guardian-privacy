<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Commands;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianPrivacy\PrivacyPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->plugin(PrivacyPlugin::make(dataExportQueue: true))]);
});

// Without deleting inactive accounts, only the exports are pruned.
test('queued exports are pruned with the rest', function () {
    $this->artisan('guardian:prune')
        ->expectsOutput('Pruned 0 data export(s).')
        ->assertSuccessful();
});

test('they can be named', function () {
    $this->artisan('guardian:prune', ['--days' => ['events=5']])
        ->expectsOutput('There is nothing named [events] to prune: use one of data-exports.')
        ->assertFailed();
});
