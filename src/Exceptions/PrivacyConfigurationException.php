<?php

namespace Datalogix\GuardianPrivacy\Exceptions;

use Datalogix\Guardian\Exceptions\ConfigurationException;

class PrivacyConfigurationException extends ConfigurationException
{
    public static function invalidInactiveAccounts(string $fortressId): self
    {
        return new self("The fortress [{$fortressId}] deletes inactive accounts: `warnBeforeDays` must be at least 1, and less than `deleteAfterDays`.");
    }

    public static function daysWithinTheWarning(string $fortressId, int $days, int $warnBeforeDays): self
    {
        return new self("The fortress [{$fortressId}] warns inactive accounts {$warnBeforeDays} days before deleting them: `--days=inactive-accounts={$days}` must be more than that, or every account would be warned.");
    }

    public static function invalidTermsDocument(string $fortressId, string $document, string $problem): self
    {
        return new self("The fortress [{$fortressId}] asks to accept the terms document [{$document}], which {$problem}.");
    }
}
