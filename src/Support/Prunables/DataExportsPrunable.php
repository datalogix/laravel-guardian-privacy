<?php

namespace Datalogix\GuardianPrivacy\Support\Prunables;

use Datalogix\Guardian\Contracts\Prunable;
use Datalogix\GuardianPrivacy\Support\Auth\DataExportFiles;

class DataExportsPrunable implements Prunable
{
    public function prune(array $fortresses, ?int $days = null): int
    {
        return app(DataExportFiles::class)->prune($days);
    }

    public function describeCount(int $count): string
    {
        return "{$count} data export(s)";
    }
}
