<?php

namespace Datalogix\GuardianPrivacy\Actions;

use Datalogix\Guardian\Actions\Concerns\HasRateLimiter;
use Datalogix\Guardian\Events\LoggingOut;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianPrivacy\Exceptions\DeleteAccountException;
use Datalogix\GuardianPrivacy\Exceptions\PrivacyPasswordConfirmationException;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Support\Auth\AccountDeleter;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Session;

class DeleteAccount
{
    use HasRateLimiter;

    /**
     * @param  Model&Authenticatable  $user
     * @param  array<string, mixed>  $data
     */
    public function __invoke(Model $user, array $data = []): void
    {
        if (! Guardian::passwordWasRecentlyConfirmed()) {
            throw PrivacyPasswordConfirmationException::requiredForDeletingAccount();
        }

        $fortress = Guardian::getCurrentOrDefaultFortress();

        $this->reserveAttempt(
            $this->throttleKey(UserAttributes::keyOf($user), includeIp: false),
            PrivacyPlugin::for($fortress)->getDeleteAccountFeature()->getMaxAttempts(),
            fn (int $seconds): never => throw DeleteAccountException::rateLimited($seconds),
        );

        if (Guardian::getIdentifierType()->normalize((string) ($data['confirmation'] ?? '')) !== static::confirmationFor($user)) {
            throw DeleteAccountException::confirmationMismatch();
        }

        // First: if it fails, the user is still logged in to an account that is still there.
        app(AccountDeleter::class)->delete($fortress, $user);

        // Logging out saves a new remember token, which would bring a deleted user back.
        Guardian::user()?->setRememberToken(null);

        // What is kept about this browser, in every fortress: invalidating the session logs them all out.
        event(new LoggingOut($fortress, $user));
        Guardian::auth()->logout();
        Session::invalidate();
        Session::regenerateToken();
    }

    public static function confirmationFor(Model $user): string
    {
        $identifierKey = Guardian::getIdentifierType();

        return (string) $identifierKey->normalize((string) $user->getAttribute($identifierKey->value));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'confirmation' => ['required', 'string'],
        ];
    }
}
