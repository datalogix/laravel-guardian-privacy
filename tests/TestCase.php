<?php

namespace Datalogix\GuardianPrivacy\Tests;

use Datalogix\Guardian\Testing\TestCase as GuardianTestCase;
use Datalogix\GuardianPrivacy\PrivacyServiceProvider;

/**
 * Guardian's own test case, with the plugin installed.
 */
abstract class TestCase extends GuardianTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), PrivacyServiceProvider::class];
    }

    protected function fixtureViewPaths(): array
    {
        return [__DIR__.'/Fixtures/views/guardian'];
    }
}
