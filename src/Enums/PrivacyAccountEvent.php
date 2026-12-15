<?php

namespace Datalogix\GuardianPrivacy\Enums;

use Datalogix\Guardian\Contracts\SecurityEventType;
use Datalogix\Guardian\Enums\Concerns\HasSecurityEventDefaults;

enum PrivacyAccountEvent: string implements SecurityEventType
{
    use HasSecurityEventDefaults;

    case DataExported = 'data_exported';

    case AccountDeleted = 'account_deleted';

    case InactiveAccountDeleted = 'inactive_account_deleted';

    case TermsAccepted = 'terms_accepted';

    /**
     * A deleted account has nobody to show it to: kept only when asked for.
     */
    public function isKeptByDefault(): bool
    {
        return ! in_array($this, [self::AccountDeleted, self::InactiveAccountDeleted], true);
    }

    public function describe(array $details = []): string
    {
        return match ($this) {
            self::TermsAccepted => is_array($details['documents'] ?? null) && $details['documents'] !== []
                ? __('You accepted :documents', ['documents' => implode(', ', array_map(
                    fn (string $document, mixed $version): string => "{$document} ({$version})",
                    array_keys($details['documents']),
                    $details['documents'],
                ))])
                : $this->label(),
            default => $this->label(),
        };
    }

    /**
     * Accepting the terms changes nothing of how the account is protected.
     */
    public function isSecurityEvent(): bool
    {
        return $this !== self::TermsAccepted;
    }

    public function label(): string
    {
        return match ($this) {
            self::DataExported => __('Your account data was exported'),
            self::AccountDeleted => __('Your account was deleted'),
            self::InactiveAccountDeleted => __('Your inactive account was deleted'),
            self::TermsAccepted => __('You accepted the terms'),
        };
    }

    public function lines(array $details = []): array
    {
        return match ($this) {
            self::DataExported => [__('A copy of the data of your account was just exported.')],
            self::AccountDeleted => [__('Your account and its data were just deleted.')],
            self::InactiveAccountDeleted => [__('Your account and its data were deleted, as it was not used for a long time.')],
            self::TermsAccepted => [],
        };
    }

    public function isNotifiedByDefault(): bool
    {
        return $this->isSecurityEvent();
    }

    /**
     * Deleted for being inactive, after a warning: not something to contact you about.
     */
    public function isCausedByApplication(): bool
    {
        return $this === self::InactiveAccountDeleted;
    }

    /**
     * There is no password left to reset once the account is deleted.
     */
    public function isRecoverableByPasswordReset(): bool
    {
        return $this === self::DataExported;
    }
}
