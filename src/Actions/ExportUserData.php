<?php

namespace Datalogix\GuardianPrivacy\Actions;

use Datalogix\Guardian\Actions\Concerns\HasRateLimiter;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianPrivacy\Enums\PrivacyAccountEvent;
use Datalogix\GuardianPrivacy\Exceptions\DataExportException;
use Datalogix\GuardianPrivacy\Exceptions\PrivacyPasswordConfirmationException;
use Datalogix\GuardianPrivacy\Jobs\PrepareDataExport;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Support\Auth\DataExport;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * The data of the user, right away, or null when it is made in the queue and sent by e-mail.
 */
class ExportUserData
{
    use HasRateLimiter;

    public const DECAY_SECONDS = 3600;

    /**
     * @param  Model&Authenticatable  $user
     * @return array<string, mixed>|null
     */
    public function __invoke(Model $user): ?array
    {
        if (! Guardian::passwordWasRecentlyConfirmed()) {
            throw PrivacyPasswordConfirmationException::requiredForExportingData();
        }

        $fortress = Guardian::getCurrentOrDefaultFortress();

        $this->reserveAttempt(
            $this->throttleKey(UserAttributes::keyOf($user), includeIp: false),
            PrivacyPlugin::for($fortress)->getDataExportFeature()->getMaxAttempts(),
            fn (int $seconds): never => throw DataExportException::rateLimited($seconds),
            static::DECAY_SECONDS,
        );

        // Recorded when asked for: someone with a stolen session gets the data either way.
        $fortress->recordAccountEvent($user, PrivacyAccountEvent::DataExported);

        if (PrivacyPlugin::for($fortress)->shouldQueueDataExport()) {
            dispatch(new PrepareDataExport($user, $fortress->getId()));

            return null;
        }

        return app(DataExport::class)->collect($fortress, $user);
    }
}
