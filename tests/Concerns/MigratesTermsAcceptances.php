<?php

namespace Datalogix\GuardianPrivacy\Tests\Concerns;

/**
 * The table of the terms acceptances, created before the fortresses are registered, whatever features they use.
 */
trait MigratesTermsAcceptances
{
    protected function packageMigrationPaths(): array
    {
        return [dirname(__DIR__, 2).'/database/migrations/2026_01_01_001000_create_terms_acceptances_table.php'];
    }
}
