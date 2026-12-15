<?php

namespace Datalogix\GuardianPrivacy\Exceptions;

use Datalogix\Guardian\Exceptions\Concerns\HasRateLimitedMessage;
use Illuminate\Validation\ValidationException;

class DeleteAccountException extends ValidationException
{
    use HasRateLimitedMessage;

    public static function confirmationMismatch(): static
    {
        return static::withMessages([
            'confirmation' => [__('What you typed does not match.')],
        ]);
    }

    public static function rateLimited(int $seconds): static
    {
        return static::withRateLimitedMessage('confirmation', $seconds);
    }
}
