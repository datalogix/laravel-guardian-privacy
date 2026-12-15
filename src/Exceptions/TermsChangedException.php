<?php

namespace Datalogix\GuardianPrivacy\Exceptions;

/**
 * A document got a new version while the page showed the previous one.
 */
class TermsChangedException extends AcceptTermsException
{
    public static function changed(string $document, string $label): static
    {
        return static::withMessages([
            "accepted.{$document}" => [__('The :document changed while you were reading it. Please read it again.', ['document' => $label])],
        ]);
    }
}
