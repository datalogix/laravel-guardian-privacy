<?php

namespace Datalogix\GuardianPrivacy\Support\Auth;

use Datalogix\Guardian\Events\CollectingUserData;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Database\UserAttributes;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * What the user can take: what Guardian keeps, without a secret (passwords, tokens),
 * then the sections of the plugins and of the application.
 */
class DataExport
{
    /**
     * @return array<string, mixed>
     */
    public function collect(Fortress $fortress, Model $user): array
    {
        $identifier = $fortress->getIdentifierType()->value;

        $data = [
            'exported_at' => now()->toIso8601String(),
            'account' => array_filter([
                'name' => UserAttributes::get($user, 'name'),
                'email' => UserAttributes::get($user, 'email'),
                $identifier => UserAttributes::get($user, $identifier),
                'email_verified_at' => $this->date(UserAttributes::get($user, 'email_verified_at')),
                'created_at' => $this->date(UserAttributes::get($user, 'created_at')),
            ], fn ($value): bool => $value !== null),
        ];

        $event = new CollectingUserData($fortress, $user);
        event($event);

        return [
            ...$data,
            ...$event->sections(),
        ];
    }

    protected function date(mixed $value): mixed
    {
        return $value instanceof DateTimeInterface ? $value->format(DATE_ATOM) : $value;
    }
}
