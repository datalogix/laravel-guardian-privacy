# Privacy

Privacy pages for Laravel Guardian: the data export, the account deletion, the inactive accounts and the acceptance of your terms, for the LGPD and the GDPR.

## Installation

```bash
composer require datalogix/laravel-guardian-privacy
```

```php
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPrivacy\PrivacyPlugin;

Guardian::registerFortress(Fortress::make()->product()->default()->plugin(PrivacyPlugin::make()));
```

The data export and the account deletion are on by default. Both ask for the password to be confirmed, so the fortress needs `passwordConfirmation()`, which every preset has. Run `php artisan migrate` once the [terms](#terms) or the [inactive accounts](#inactive-accounts) are on.

## Data export

At `/account/export`, users download their data as JSON: the account (name, e-mail, identifier, when it was verified and created) and what the plugins keep, like the activity. It never has a password or another secret. Add the data of your application:

```php
PrivacyPlugin::make(dataExportUsing: fn ($user, $fortress) => ['orders' => $user->orders->toArray()])
```

A listener of `Datalogix\Guardian\Events\CollectingUserData` can add a section too, with `$event->addSection('invoices', [...])`. To collect the data yourself: `app(\Datalogix\GuardianPrivacy\Support\Auth\DataExport::class)->collect($fortress, $user)`.

When it takes long, `dataExportQueue: true` makes the file in the queue:

- The user gets an e-mail with a link that works for 24 hours, only while logged in to that account.
- Nothing is made for an account deleted meanwhile, or that can no longer access the fortress.
- `guardian:prune` deletes the expired files, or with `--days=data-exports=N` those older than `N` days.

## Account deletion

At `/account/delete`, users type their identifier (the e-mail by default) to delete their account. It deletes the model, logs this browser out of every fortress, and tells the e-mail of the account with a [security event](#account-events), when a plugin sends them.

Delete the data of your application in a listener of `AccountDeleting`: it runs in the transaction of the deletion, so what it deletes in the database comes back if deleting fails. To anonymize instead:

```php
PrivacyPlugin::make(deleteAccountUsing: fn ($user) => $user->anonymize())
```

What happens to what Guardian and its plugins keep about the user, unless `guardian.forget_deleted_users` is `false`:

- **Deleted**: all of it is deleted, with the export files and the acceptances of the terms.
- **Anonymized** (the user is still there): the same. Its password is also replaced, and its other browsers are logged out.
- **Soft deleted**: only the secrets are deleted. The activity, the acceptances and the export files that haven't expired **stay until the user is force deleted**, so force delete it, or call `Guardian::forgetUser($user)`, when the law asks you to erase the data.

## Inactive accounts

Deletes the accounts nobody used for a while, warned by e-mail before:

```php
PrivacyPlugin::make(inactiveAccounts: ['deleteAfterDays' => 365, 'warnBeforeDays' => 30])
```

`guardian:prune` warns and deletes. See what it would do first, without doing it:

```bash
php artisan guardian:inactive-accounts
php artisan guardian:inactive-accounts --fortress=admin
```

What counts as using the account:

- Any request of a logged-in user, on your own routes and with a token of an API too, with any guard that gives the user model of the fortress. It is written at most once a day, without the events of the model.
- The users already there count from the migration. One created later and never used counts from its `created_at`; without timestamps, it is kept.

When an account is deleted:

- Only once its warning was **sent** at least `warnBeforeDays` before. A warning that fails, or that is still in the queue, doesn't count: the next `guardian:prune` sends another. Keep the queue running, or users get one for each day it was stopped.
- An account without an e-mail can't be warned. It is deleted after the same days.
- Only users the fortress lets in (`canAccessFortress()`) are warned and deleted.
- It is deleted like in the [account deletion](#account-deletion), with `deleteAccountUsing` too. An anonymized account isn't warned or deleted again.
- One that fails to be deleted doesn't stop the others, but the command fails.

`guardian:prune --days=inactive-accounts=N` uses `N` in place of `deleteAfterDays` once. It must be more than `warnBeforeDays`.

## Terms

Users accept your documents on registering, and again each time the version of one changes:

```php
PrivacyPlugin::make(acceptTerms: [
    'terms-of-use' => ['label' => 'Terms of use', 'version' => '2026-11', 'content' => resource_path('legal/terms-of-use.md')],
    'privacy-policy' => ['label' => 'Privacy policy', 'version' => '2026-10', 'url' => fn () => route('privacy')],
])
```

| Document  | Description                                                                                                              |
| --------- | ------------------------------------------------------------------------------------------------------------------------ |
| the key   | Up to 64 characters                                                                                                      |
| `version` | Required. A string of up to 64 characters, or a closure                                                                  |
| `content` | A Markdown, HTML (`.html`, `.htm`) or PDF file, or a closure returning Markdown, a view or HTML. Its HTML is not escaped |
| `url`     | A link, or a closure. Needed without `content`                                                                           |
| `label`   | Its name, translated. The key in headline case without it                                                                |

The closures get the fortress, so the documents may come from the database. They run on the requests of logged-in users: cache what they read.

- **Registering**: one checkbox accepts every document. The form sends back the versions it showed: if one changed meanwhile, nobody is registered, and the form shows the current version to be accepted again. The same goes for the page that completes an OAuth registration.
- **Logged in**: users who haven't accepted a current version go to `/terms/accept` first, after verifying the e-mail. There, a document that changed while being read is shown again. The data export, the account deletion and logging out stay open.
- **Your own routes**: those of `authenticatedRoutes()` ask too. Add `PrivacyPlugin::get()->getTermsMiddleware()` to the others.
- **Several fortresses**: an acceptance counts in every fortress with the same users, by key and version. **Documents with different texts need different keys.**

Each acceptance keeps the document, its version, a hash of its content (none for a document only linked), the fortress, the time, the IP address and the browser. The data export includes them (`terms_acceptances`). Nothing is asked until the table is migrated.

## Options

| Option               | Default | Description                                                                                                      |
| -------------------- | ------- | ---------------------------------------------------------------------------------------------------------------- |
| `dataExport`         | `true`  | The data export                                                                                                  |
| `dataExportUsing`    | none    | Adds the data of your application                                                                                |
| `dataExportQueue`    | `false` | Makes the file in the queue                                                                                      |
| `deleteAccount`      | `true`  | The account deletion                                                                                             |
| `deleteAccountUsing` | none    | Replaces `$user->delete()`                                                                                       |
| `acceptTerms`        | off     | The documents to accept, by key, or `false`                                                                      |
| `inactiveAccounts`   | off     | `deleteAfterDays` (required) and `warnBeforeDays` (`30`, at least 1 and less than `deleteAfterDays`), or `false` |

The pages also take `dataExportRouteSlug`, `deleteAccountLayout`, `acceptTermsRouteName`...: see [the options of a page](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#the-options-of-a-page). `dataExportMaxAttempts` is 3 an hour per user. `deleteAccountMaxAttempts` and `acceptTermsMaxAttempts` have no limit by default; one you give is per user and minute.

| Config (`guardian-privacy`)    | Default                      | Description                                                                                          |
| ------------------------------ | ---------------------------- | ---------------------------------------------------------------------------------------------------- |
| `data_export.disk`             | `null`                       | Disk of the queued files, the default one if `null` (`GUARDIAN_DATA_EXPORT_DISK`). Use a private one |
| `data_export.expire_hours`     | `24`                         | How long their link works (`GUARDIAN_DATA_EXPORT_EXPIRE_HOURS`)                                      |
| `tables.terms_acceptances`     | `guardian_terms_acceptances` | Table of the acceptances. Don't rename it or the columns after migrating                             |
| `columns.last_active_at`       | `last_active_at`             | Column of when the user was last active                                                              |
| `columns.inactivity_warned_at` | `inactivity_warned_at`       | Column of when it was warned                                                                         |
| `columns.anonymized_at`        | `anonymized_at`              | Column of when it was anonymized                                                                     |

## Pages

| Key              | Livewire component | Inertia page             |
| ---------------- | ------------------ | ------------------------ |
| `data-export`    | `DataExport`       | `Guardian/DataExport`    |
| `delete-account` | `DeleteAccount`    | `Guardian/DeleteAccount` |
| `accept-terms`   | `AcceptTerms`      | `Guardian/AcceptTerms`   |

`PrivacyPlugin::get()` gives their URLs: `getDataExportUrl()`, `getDeleteAccountUrl()` and `getAcceptTermsUrl()`.

## Events

`AccountDeleting` and `AccountDeleted` are dispatched before and after a deletion, with the `fortress` and the `user`.

### Account events

| `PrivacyAccountEvent`      | Security event | Description                                                         |
| -------------------------- | -------------- | ------------------------------------------------------------------- |
| `data_exported`            | Yes            | The export was asked for                                            |
| `account_deleted`          | Yes            | Kept in the activity only when asked for. Goes to the e-mail it had |
| `inactive_account_deleted` | Yes            | The same, for an inactive account                                   |
| `terms_accepted`           | No             | With the `documents` and their versions                             |

## Notifications

| Notification                  | Constructor      | Queue                  |
| ----------------------------- | ---------------- | ---------------------- |
| `DataExportReadyNotification` | `$url`, `$hours` | `guardian.queues.mail` |
| `InactiveAccountNotification` | `$days`, `$url`  | `guardian.queues.mail` |

See [changing a notification](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#changing-a-notification). One in place of `InactiveAccountNotification` must extend it, or its warnings don't count.

## Documentation

- [Using a plugin](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#using-a-plugin)
- [Publishing](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing): the tags of this plugin are `guardian-privacy-config` and `guardian-privacy-lang`. If you published the `terms-acceptance` view or the `TermsAcceptance` component, update your copy: `fields.terms` now takes the versions shown (`$versions` in the view, the `termsVersions` prop in Inertia) instead of `true`, which no longer registers anyone.
