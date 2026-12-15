<?php

namespace Datalogix\GuardianPrivacy\Tests\Concerns;

/**
 * The inactivity columns of the users table, added before the fortresses are registered, whatever features they use.
 */
trait MigratesInactivityColumns
{
    protected function packageMigrationPaths(): array
    {
        return [dirname(__DIR__, 2).'/database/migrations/2026_01_01_001001_add_inactivity_columns_to_users_table.php'];
    }
}
