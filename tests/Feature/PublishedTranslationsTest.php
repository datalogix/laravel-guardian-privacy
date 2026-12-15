<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature;

use Datalogix\Guardian\Testing\Concerns\ChecksPublishedTranslations;

uses(ChecksPublishedTranslations::class);

test('the published translations win over the bundled ones', function () {
    $this->assertPublishedTranslationsWin('guardian-privacy', dirname(__DIR__, 2).'/resources/lang');
});
