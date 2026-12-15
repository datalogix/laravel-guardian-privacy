<?php

namespace Datalogix\GuardianPrivacy\Support\Prunables;

use Datalogix\Guardian\Contracts\Prunable;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Support\Auth\InactiveAccounts;
use Throwable;

/**
 * Warns the inactive accounts, and deletes those warned long enough before. A fortress that fails doesn't keep the
 * others: its failure is thrown after them, so the command fails.
 */
class InactiveAccountsPrunable implements Prunable
{
    public function prune(array $fortresses, ?int $days = null): int
    {
        $deleted = 0;
        $failure = null;

        foreach ($fortresses as $fortress) {
            if (PrivacyPlugin::tryFor($fortress)?->deletesInactiveAccounts()) {
                try {
                    $deleted += app(InactiveAccounts::class)->run($fortress, $days);
                } catch (Throwable $exception) {
                    $failure instanceof Throwable ? report($exception) : $failure = $exception;
                }
            }
        }

        if ($failure instanceof Throwable) {
            throw $failure;
        }

        return $deleted;
    }

    public function describeCount(int $count): string
    {
        return "{$count} inactive account(s)";
    }
}
