<?php

namespace Datalogix\GuardianPrivacy\Actions;

use Datalogix\Guardian\Actions\Concerns\HasRateLimiter;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianPrivacy\Exceptions\AcceptTermsException;
use Datalogix\GuardianPrivacy\Exceptions\TermsChangedException;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Support\Auth\TermsAcceptances;
use Illuminate\Database\Eloquent\Model;

/**
 * The documents the user has yet to accept, each ticked under `accepted.{key}`, with the version the page
 * showed under `versions.{key}`: one changed meanwhile is read again before being accepted.
 */
class AcceptTerms
{
    use HasRateLimiter;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(Model $user, array $data = []): void
    {
        $fortress = Guardian::getCurrentOrDefaultFortress();
        $plugin = PrivacyPlugin::for($fortress);
        $pending = $plugin->getPendingTermsDocuments($user);

        if ($pending === []) {
            return;
        }

        $this->reserveAttempt(
            $this->throttleKey(UserAttributes::keyOf($user), includeIp: false),
            $plugin->getAcceptTermsFeature()->getMaxAttempts(),
            // Under the first checkbox: the page shows no error of its own.
            fn (int $seconds): never => throw AcceptTermsException::rateLimited($seconds, array_key_first($pending)),
        );

        foreach ($pending as $key => $document) {
            if (($data['versions'][$key] ?? null) !== $document->version($fortress)) {
                throw TermsChangedException::changed($key, __($document->label));
            }

            if (! filter_var($data['accepted'][$key] ?? false, FILTER_VALIDATE_BOOL)) {
                throw AcceptTermsException::notAccepted($key, __($document->label));
            }
        }

        app(TermsAcceptances::class)->accept($fortress, $user, $pending);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        $user = Guardian::user();
        $rules = ['accepted' => ['array'], 'versions' => ['array']];

        foreach ($user instanceof Model ? array_keys(PrivacyPlugin::get()->getPendingTermsDocuments($user)) : [] as $key) {
            $rules["accepted.{$key}"] = ['accepted'];
            $rules["versions.{$key}"] = ['required', 'string'];
        }

        return $rules;
    }
}
