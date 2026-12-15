<?php

namespace Datalogix\GuardianPrivacy\Support\Terms;

use Closure;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The checkbox of the registration form, whose value is the versions it showed (`getTermsVersionsValue()`): each
 * document must still have the one shown, or it is to be read again.
 */
class AcceptedTerms implements ValidationRule
{
    /**
     * Not ticked, it has no value: checked all the same.
     */
    public bool $implicit = true;

    public function __construct(protected PrivacyPlugin $plugin) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $shown = is_string($value) ? json_decode($value, true) : null;

        if (! is_array($shown)) {
            $fail('validation.accepted')->translate();

            return;
        }

        $documents = $this->plugin->getTermsDocuments();

        foreach ($this->plugin->getTermsVersions() as $key => $version) {
            if (($shown[$key] ?? null) !== $version) {
                $fail(__('The :document changed while you were reading it. Please read it again.', ['document' => __($documents[$key]->label)]));

                return;
            }
        }
    }
}
