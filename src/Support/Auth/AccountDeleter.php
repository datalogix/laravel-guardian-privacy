<?php

namespace Datalogix\GuardianPrivacy\Support\Auth;

use Datalogix\Guardian\Events\RevokingAccess;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianPrivacy\Enums\PrivacyAccountEvent;
use Datalogix\GuardianPrivacy\Events\AccountDeleted;
use Datalogix\GuardianPrivacy\Events\AccountDeleting;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Deletes an account, asked for by its user or for being inactive: with `deleteAccountUsing` of the fortress,
 * or `$user->delete()`, then forgets it and tells it.
 */
class AccountDeleter
{
    /**
     * @param  Model&Authenticatable  $user
     * @param  PrivacyAccountEvent  $event  `AccountDeleted` when asked for by its user, `InactiveAccountDeleted` otherwise.
     * @param  array<string, mixed>  $details  Recorded with the event.
     */
    public function delete(Fortress $fortress, Model $user, PrivacyAccountEvent $event = PrivacyAccountEvent::AccountDeleted, array $details = []): void
    {
        $email = UserAttributes::get($user, 'email');

        // The listeners of AccountDeleting in the same transaction, so the data of the application they delete
        // comes back if deleting fails.
        Guardian::wrapInDatabaseTransaction(function () use ($fortress, $user): void {
            event(new AccountDeleting($fortress, $user));

            (PrivacyPlugin::for($fortress)->getAccountDeleter() ?? fn (Model $user) => $user->delete())($user);
        });

        $anonymized = $user->exists && (! method_exists($user, 'trashed') || ! $user->trashed());

        // A deleted user is forgotten by `forget_deleted_users` itself, and a soft deleted one can come back.
        // One the fortress anonymized instead is still there, with its providers and devices still able to log in.
        if ($anonymized && (config('guardian.forget_deleted_users') ?? true)) {
            Guardian::forgetUser($user);
        }

        // Its other browsers too: a password nobody knows logs them out on their next request.
        if ($anonymized) {
            event(new RevokingAccess($fortress, $user, everywhere: true));
            $user->forceFill([UserAttributes::passwordColumn($user) => Hash::make(Str::random(64))]);

            // Out of the inactive accounts, or each prune would delete it again.
            if (app(InactiveAccounts::class)->tracks($user)) {
                $user->forceFill([InactiveAccounts::anonymizedColumn() => now()]);
            }

            $user->save();
        }

        // Logging out saves a new remember token, which would bring a deleted user back.
        $user->setRememberToken(null);

        // One still there, anonymized or soft deleted: the cookies of its other browsers must stop logging in.
        if ($user->exists && filled($user->getRememberTokenName())) {
            $user->forceFill([$user->getRememberTokenName() => null])->save();
        }

        // Also without an e-mail: the listeners may tell it another way.
        $fortress->recordAccountEvent($user, $event, $details, mailTo: filled($email) ? (string) $email : null);

        event(new AccountDeleted($fortress, $user));
    }
}
