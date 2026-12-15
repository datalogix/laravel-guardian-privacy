<?php

namespace Datalogix\GuardianPrivacy\Support\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\FortressRegistry;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianPrivacy\Enums\PrivacyAccountEvent;
use Datalogix\GuardianPrivacy\Exceptions\PrivacyConfigurationException;
use Datalogix\GuardianPrivacy\Notifications\InactiveAccountNotification;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use DateTimeInterface;
use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\LazyCollection;
use Throwable;

/**
 * The accounts nobody used for a while: warned by e-mail some days before, then deleted like their users would.
 * Each request of a logged-in user counts as using it, at most once a day. One never used counts from its creation.
 */
class InactiveAccounts
{
    public static function lastActiveColumn(): string
    {
        return config('guardian-privacy.columns.last_active_at') ?? 'last_active_at';
    }

    public static function warnedColumn(): string
    {
        return config('guardian-privacy.columns.inactivity_warned_at') ?? 'inactivity_warned_at';
    }

    public static function anonymizedColumn(): string
    {
        return config('guardian-privacy.columns.anonymized_at') ?? 'anonymized_at';
    }

    /**
     * Whether a fortress deleting inactive accounts keeps this user, whatever the guard it logged in with:
     * its table then has the columns.
     */
    public function tracks(Model $user): bool
    {
        foreach (app(FortressRegistry::class)->all() as $fortress) {
            if (! PrivacyPlugin::tryFor($fortress)?->deletesInactiveAccounts()) {
                continue;
            }

            // A guard without an Eloquent provider has no model to compare.
            if (($model = $fortress->findUserModelClass()) && $user instanceof $model) {
                return true;
            }
        }

        return false;
    }

    /**
     * Without saving the model, so its events don't run on each request: a warning sent is dropped too.
     */
    public function touch(Model $user): void
    {
        // Not migrated yet, like right after a deploy: nothing to keep it in.
        if (! UserAttributes::has($user, static::lastActiveColumn())) {
            return;
        }

        $lastActive = UserAttributes::get($user, static::lastActiveColumn());

        if ($lastActive !== null && Date::parse($lastActive)->isAfter(now()->subDay())) {
            return;
        }

        $columns = [static::lastActiveColumn() => now(), static::warnedColumn() => null];

        $user->newQueryWithoutScopes()->whereKey($user->getKey())->update($columns);
        $user->forceFill($columns)->syncOriginalAttributes(array_keys($columns));
    }

    /**
     * The users of the request, whatever the guard that found them: only of the guards it used, as making another
     * one could fail.
     */
    public function touchAuthenticated(): void
    {
        /** @var array<string, Guard> $guards */
        $guards = (fn (): array => $this->guards)->call(app(AuthManager::class));

        foreach ($guards as $guard) {
            $user = $guard->hasUser() ? $guard->user() : null;

            if ($user instanceof Model && $this->tracks($user)) {
                $this->touch($user);
            }
        }
    }

    /**
     * The days before the deletion count from here. Not for a user active since the warning was made, which may have
     * waited in the queue.
     */
    public function markWarned(Model $user, ?string $lastActiveAt): void
    {
        $user->newQueryWithoutScopes()->whereKey($user->getKey())->where(static::lastActiveColumn(), $lastActiveAt)->update([static::warnedColumn() => now()]);
    }

    /**
     * Those to warn: inactive long enough for their account to go within the days of the warning.
     *
     * @return Builder<Model&Authenticatable>
     */
    public function toWarn(Fortress $fortress, ?int $deleteAfterDays = null): Builder
    {
        [$deleteAfter, $warnBefore] = $this->days($fortress, $deleteAfterDays);

        return $this->inactiveSince($this->query($fortress), now()->subDays($deleteAfter - $warnBefore))
            ->whereNull(static::warnedColumn());
    }

    /**
     * Those to delete: inactive for the days, and warned at least the days of the warning before.
     *
     * @return Builder<Model&Authenticatable>
     */
    public function toDelete(Fortress $fortress, ?int $deleteAfterDays = null): Builder
    {
        [$deleteAfter, $warnBefore] = $this->days($fortress, $deleteAfterDays);

        return $this->inactiveSince($this->query($fortress), now()->subDays($deleteAfter))
            ->where(static::warnedColumn(), '<=', now()->subDays($warnBefore));
    }

    /**
     * The users of the query the fortress lets in: others of the same model belong to another fortress.
     * By key, as warning and deleting them changes what the query finds.
     *
     * @param  Builder<Model&Authenticatable>  $query
     * @return LazyCollection<int, Model&Authenticatable>
     */
    public function accessible(Fortress $fortress, Builder $query): LazyCollection
    {
        return $query->lazyById()->filter(fn (Model&Authenticatable $user): bool => $fortress->canAccess($user));
    }

    /**
     * Warns, then deletes: one warned today is deleted only once its days pass. Returns how many were deleted.
     * `$deleteAfterDays` (from `guardian:prune --days`) takes the place of the fortress's, never the warning.
     * A user that cannot be deleted doesn't keep the others: the failure is thrown after them.
     */
    public function run(Fortress $fortress, ?int $deleteAfterDays = null): int
    {
        $warnBefore = $this->days($fortress)[1];

        $this->accessible($fortress, $this->toWarn($fortress, $deleteAfterDays))->each(function (Model&Authenticatable $user) use ($fortress, $warnBefore): void {
            $lastActiveAt = $user->getRawOriginal(static::lastActiveColumn());

            // Marked all the same without an e-mail: the days of the warning still pass before it goes.
            if (! UserAttributes::canReceiveMail($user)) {
                $this->markWarned($user, $lastActiveAt);

                return;
            }

            rescue(function () use ($fortress, $user, $warnBefore, $lastActiveAt): void {
                $notification = app(InactiveAccountNotification::class, [
                    'days' => $warnBefore,
                    'url' => $fortress->getLoginFeature()->getUrl() ?? $fortress->getUrl(),
                ]);
                $notification->lastActiveAt = $lastActiveAt;

                // Marked once sent. canReceiveMail() checked that it has notify().
                $user->notify($notification); // @phpstan-ignore method.notFound
            });
        });

        $deleted = 0;
        $failure = null;

        $this->accessible($fortress, $this->toDelete($fortress, $deleteAfterDays))->each(function (Model&Authenticatable $user) use ($fortress, &$deleted, &$failure): void {
            try {
                app(AccountDeleter::class)->delete($fortress, $user, PrivacyAccountEvent::InactiveAccountDeleted);
                $deleted++;
            } catch (Throwable $exception) {
                $failure instanceof Throwable ? report($exception) : $failure = $exception;
            }
        });

        if ($failure instanceof Throwable) {
            throw $failure;
        }

        return $deleted;
    }

    /**
     * @return Builder<Model&Authenticatable>
     */
    protected function query(Fortress $fortress): Builder
    {
        /** @var class-string<Model&Authenticatable> $model */
        $model = $fortress->getUserModelClass();

        // One anonymized instead of deleted is still there: it was deleted already.
        return $model::query()->whereNull(static::anonymizedColumn());
    }

    /**
     * Without a creation time, one never used is kept: it may have just registered.
     *
     * @param  Builder<Model&Authenticatable>  $query
     * @return Builder<Model&Authenticatable>
     */
    protected function inactiveSince(Builder $query, DateTimeInterface $since): Builder
    {
        $model = $query->getModel();
        $createdAt = $model->usesTimestamps() ? $model->getCreatedAtColumn() : null;

        return $query->where(fn (Builder $query) => $query
            ->where(static::lastActiveColumn(), '<', $since)
            ->when($createdAt !== null, fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                ->whereNull(static::lastActiveColumn())
                ->where($createdAt, '<', $since))));
    }

    /**
     * @return array{0: int, 1: int}
     */
    protected function days(Fortress $fortress, ?int $deleteAfterDays = null): array
    {
        $plugin = PrivacyPlugin::for($fortress);
        $warnBefore = $plugin->getInactiveWarnBeforeDays();

        // Like the configuration, which validate() checks: the accounts to warn would start in the future.
        if ($deleteAfterDays !== null && $deleteAfterDays <= $warnBefore) {
            throw PrivacyConfigurationException::daysWithinTheWarning($fortress->getId(), $deleteAfterDays, $warnBefore);
        }

        return [$deleteAfterDays ?? (int) $plugin->getInactiveDeleteAfterDays(), $warnBefore];
    }
}
