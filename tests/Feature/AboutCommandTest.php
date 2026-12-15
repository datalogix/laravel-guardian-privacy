<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Illuminate\Support\Facades\Artisan;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->basic()->default(),
        Fortress::make()->admin()->plugin(PrivacyPlugin::make(deleteAccount: false)),
    ]);
});

test('about lists the pages that are on', function () {
    Artisan::call('about', ['--only' => 'guardian', '--json' => true]);
    $about = json_decode(Artisan::output(), true)['guardian'];

    expect($about['fortress_admin_features'])->toContain('data-export')
        ->not->toContain('delete-account');
    expect($about['fortress_default_features'])->not->toContain('data-export');
});
