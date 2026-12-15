<?php

namespace Datalogix\GuardianPrivacy\Exceptions;

use Datalogix\Guardian\Exceptions\Concerns\HasRateLimitedMessage;
use Illuminate\Validation\ValidationException;

class AcceptTermsException extends ValidationException
{
    use HasRateLimitedMessage;

    public static function notAccepted(string $document, string $label): static
    {
        return static::withMessages([
            "accepted.{$document}" => [__('Please accept the :document to continue.', ['document' => $label])],
        ]);
    }

    public static function rateLimited(int $seconds, string $document): static
    {
        return static::withRateLimitedMessage("accepted.{$document}", $seconds);
    }
}
