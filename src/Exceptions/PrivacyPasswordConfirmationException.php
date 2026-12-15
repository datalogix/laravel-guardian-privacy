<?php

namespace Datalogix\GuardianPrivacy\Exceptions;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;

class PrivacyPasswordConfirmationException extends PasswordConfirmationException
{
    public static function requiredForDeletingAccount(): static
    {
        return static::withMessages([
            'password' => [__('Please confirm your password before deleting your account.')],
        ]);
    }

    public static function requiredForExportingData(): static
    {
        return static::withMessages([
            'password' => [__('Please confirm your password before exporting your data.')],
        ]);
    }
}
