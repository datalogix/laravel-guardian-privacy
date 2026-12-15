<?php

namespace Datalogix\GuardianPrivacy\Support\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\Database\AuthenticatableType;
use Datalogix\Guardian\Support\Database\ForgetsUsers;
use Datalogix\Guardian\Support\Database\HasTable;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\Guardian\Support\Requests\RequestOrigin;
use Datalogix\GuardianPrivacy\Enums\PrivacyAccountEvent;
use Datalogix\GuardianPrivacy\Support\Terms\TermsDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;

/**
 * Each time a user accepted the terms, kept in the `guardian_terms_acceptances` table: what proves it.
 */
class TermsAcceptances
{
    use ForgetsUsers, HasTable;

    /**
     * The versions this browser's user was found to have accepted, so each request doesn't ask the database.
     */
    public const SESSION_KEY = 'guardian.privacy.terms';

    public function table(): string
    {
        return config('guardian-privacy.tables.terms_acceptances') ?? 'guardian_terms_acceptances';
    }

    /**
     * Each with its current version and the hash of its content.
     *
     * @param  array<string, TermsDocument>  $documents
     */
    public function accept(Fortress $fortress, Model $user, array $documents): void
    {
        $now = now();
        $versions = array_map(fn (TermsDocument $document): string => $document->version($fortress), $documents);

        $this->query()->insert(array_map(fn (TermsDocument $document): array => [
            'fortress_id' => $fortress->getId(),
            'authenticatable_type' => AuthenticatableType::of($user),
            'authenticatable_id' => UserAttributes::keyOf($user),
            'document' => $document->key,
            'version' => $versions[$document->key],
            'content_hash' => $document->hash($fortress),
            'ip_address' => RequestOrigin::ip(),
            'user_agent' => RequestOrigin::userAgent(),
            'accepted_at' => $now,
        ], array_values($documents)));

        $fortress->recordAccountEvent($user, PrivacyAccountEvent::TermsAccepted, ['documents' => $versions]);
    }

    /**
     * The documents whose version the user hasn't accepted, none without the table: nothing could be kept.
     *
     * @param  array<string, string>  $documents  The version of each document, by key.
     * @return array<int, string>
     */
    public function pending(Model $user, array $documents): array
    {
        $remembered = $this->remembered($user, $documents);

        if ($documents === [] || (request()->hasSession() && request()->session()->get(static::SESSION_KEY) === $remembered)) {
            return [];
        }

        if (! $this->isAvailable()) {
            return [];
        }

        $accepted = $this->query()
            ->whereIn('authenticatable_type', AuthenticatableType::candidates($user))
            ->where('authenticatable_id', UserAttributes::keyOf($user))
            ->where(function (Builder $query) use ($documents): void {
                foreach ($documents as $document => $version) {
                    $query->orWhere(fn (Builder $query) => $query->where('document', $document)->where('version', $version));
                }
            })
            ->distinct()
            ->pluck('document')
            ->all();

        $pending = array_values(array_diff(array_keys($documents), $accepted));

        if ($pending === [] && request()->hasSession()) {
            request()->session()->put(static::SESSION_KEY, $remembered);
        }

        return $pending;
    }

    /**
     * The oldest first.
     *
     * @return array<int, array{document: string, version: string, content_hash: ?string, fortress_id: string, ip_address: ?string, accepted_at: ?string}>
     */
    public function list(Model $user): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        return $this->query()
            ->whereIn('authenticatable_type', AuthenticatableType::candidates($user))
            ->where('authenticatable_id', UserAttributes::keyOf($user))
            ->oldest('accepted_at')
            ->orderBy('id')
            ->get(['document', 'version', 'content_hash', 'fortress_id', 'ip_address', 'accepted_at'])
            ->map(fn (object $row): array => (array) $row)
            ->all();
    }

    /**
     * @param  array<string, string>  $documents
     */
    protected function remembered(Model $user, array $documents): string
    {
        ksort($documents);

        return AuthenticatableType::of($user).'|'.UserAttributes::keyOf($user).'|'.json_encode($documents);
    }
}
