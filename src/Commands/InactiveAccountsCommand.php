<?php

namespace Datalogix\GuardianPrivacy\Commands;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\FortressRegistry;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Support\Auth\InactiveAccounts;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * What `guardian:prune` would do to the inactive accounts, without doing it.
 */
class InactiveAccountsCommand extends Command
{
    protected $signature = 'guardian:inactive-accounts {--fortress= : Only the users of this fortress}';

    protected $description = 'List the inactive accounts guardian:prune would warn or delete';

    public function handle(): int
    {
        $fortresses = array_filter(
            app(FortressRegistry::class)->all(),
            fn (Fortress $fortress): bool => PrivacyPlugin::tryFor($fortress)?->deletesInactiveAccounts()
                && ($this->option('fortress') === null || $fortress->getId() === $this->option('fortress')),
        );

        if ($fortresses === []) {
            $this->components->info('No fortress deletes inactive accounts.');

            return self::SUCCESS;
        }

        $accounts = app(InactiveAccounts::class);

        foreach ($fortresses as $fortress) {
            $rows = [
                ...$accounts->accessible($fortress, $accounts->toWarn($fortress))->map(fn (Model $user): array => $this->row($user, 'warn')),
                ...$accounts->accessible($fortress, $accounts->toDelete($fortress))->map(fn (Model $user): array => $this->row($user, 'delete')),
            ];

            $this->components->twoColumnDetail("<fg=green;options=bold>{$fortress->getId()}</>", count($rows).' account(s)');

            if ($rows !== []) {
                $this->table(['ID', 'E-mail', 'Last active', 'Next'], $rows);
            }
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    protected function row(Model $user, string $next): array
    {
        return [
            (string) $user->getKey(),
            (string) UserAttributes::get($user, 'email'),
            (string) UserAttributes::get($user, InactiveAccounts::lastActiveColumn()),
            $next,
        ];
    }
}
