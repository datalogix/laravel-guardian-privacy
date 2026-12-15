# Privacy

> Privacy pages for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): the data export, the account deletion, the inactive accounts and the acceptance of your terms, for the LGPD and the GDPR.

## Installation

```bash
composer require datalogix/laravel-guardian-privacy
```

```php
use Datalogix\GuardianPrivacy\PrivacyPlugin;

Fortress::make()->product()->default()->plugin(PrivacyPlugin::make());
```

The data export and the account deletion are on by default. Run `php artisan migrate` once the [terms](#terms) (their table) or the [inactive accounts](#inactive-accounts) (their columns) are on. See [using a plugin](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#using-a-plugin).

- The data export and the account deletion ask for the password to be confirmed: the fortress needs `passwordConfirmation()`, which every preset has, or a `PasswordConfirmationConfigurationException` is thrown.
- Invalid [inactive accounts](#inactive-accounts) or [terms documents](#terms) throw a `PrivacyConfigurationException`.

## Data export

At `/account/export`, users download their data as JSON: the account (name, e-mail, identifier, when it was verified and created) and what the plugins keep, like the activity. It never has a password or another secret. Add the data of your application:

```php
PrivacyPlugin::make(dataExportUsing: fn ($user, $fortress) => ['orders' => $user->orders->toArray()])
```

Each key is a section of the file. A listener of `Datalogix\Guardian\Events\CollectingUserData` can add a section too, with `$event->addSection('invoices', [...])`. A section name already used, like `terms_acceptances` or `activity`, throws a `LogicException`. To collect the data yourself: `app(\Datalogix\GuardianPrivacy\Support\Auth\DataExport::class)->collect($fortress, $user)`.

When it takes long, `dataExportQueue: true` makes the file in the queue:

- The user gets an e-mail with a link that works for `data_export.expire_hours` (24) hours, only while logged in to that account.
- Nothing is made for an account deleted meanwhile, or that can no longer access the fortress.
- `guardian:prune` deletes the expired files, or with `--days=data-exports=N` those older than `N` days.

## Account deletion

At `/account/delete`, users type their identifier (the e-mail by default) to delete their account. It deletes the model, logs this browser out of every fortress, and tells the e-mail of the account with a [security event](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#security-events), when a plugin sends them.

Delete the data of your application in a listener of `AccountDeleting`: it runs in the transaction of the deletion, so what it deletes in the database comes back if deleting fails. To anonymize instead:

```php
PrivacyPlugin::make(deleteAccountUsing: fn ($user) => $user->anonymize())
```

An anonymized user (still there, not soft deleted) also gets a new random password, its other browsers are logged out, and it is left out of the [inactive accounts](#inactive-accounts).

What Guardian and its plugins keep about the user, the export files and the acceptances of the terms among it, goes like for any [deleted user](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#deleted-users): with `guardian.forget_deleted_users`, an anonymized user loses it too. A soft deleted one keeps it until force deleted, so force delete it, or call `Guardian::forgetUser($user)`, when the law asks you to erase the data.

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

A document may also be a `TermsDocument`, and `[]` or `false` turns the terms off. A key or a version longer than 64 characters, no version, nothing to show or a `content` that is not a file throws a `PrivacyConfigurationException`; a closure is not checked.

The closures get the fortress, so the documents may come from the database. They run on the requests of logged-in users: cache what they read.

- **Registering**: one checkbox, in the `register.fields` slot, accepts every document. The form sends back the versions it showed: if one changed meanwhile, nobody is registered, and the form shows the current version to be accepted again. The same goes for the page that completes an OAuth registration.
- **Logged in**: users who haven't accepted a current version go to `/terms/accept` first, after verifying the e-mail. There, a document that changed while being read is shown again. The data export, the account deletion and logging out stay open.
- **Your own routes**: those with `Guardian::getAuthenticatedMiddleware()` ask too, like those of `authenticatedRoutes()` (see [routes of the application](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#routes-of-the-application)), unless they allow `accept-terms`. Next to a plain `auth` middleware, add `PrivacyPlugin::get()->getTermsMiddleware()`.
- **Several fortresses**: an acceptance counts in every fortress with the same users, by key and version. **Documents with different texts need different keys.**

Each acceptance keeps the document, its version, a hash of its content (none for a document only linked), the fortress, the time, the IP address and the browser. The data export includes them (`terms_acceptances`). Nothing is asked until the table is migrated.

A document with a PDF `content` is served at `/terms/accept/{key}.pdf`, open to guests too, as the registration form links it: keep only public texts there.

## Options

| Option                     | Default |                                                                                                                                                                                            |
| -------------------------- | ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `dataExport`               | `true`  | The data export. `dataExport*` takes [the options of a page](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#the-options-of-a-page), like those of the other pages |
| `dataExportMaxAttempts`    | `3`     | Exports an hour, per user                                                                                                                                                                  |
| `dataExportUsing`          | none    | Adds the data of your application, see [data export](#data-export)                                                                                                                         |
| `dataExportQueue`          | `false` | Makes the file in the queue                                                                                                                                                                |
| `deleteAccount`            | `true`  | The account deletion                                                                                                                                                                       |
| `deleteAccountMaxAttempts` | `false` | Attempts a minute, per user                                                                                                                                                                |
| `deleteAccountUsing`       | none    | Replaces `$user->delete()`, see [account deletion](#account-deletion)                                                                                                                      |
| `acceptTerms`              | none    | The documents to accept, by key, or `false`: see [terms](#terms)                                                                                                                           |
| `acceptTermsMaxAttempts`   | `false` | Attempts a minute, per user                                                                                                                                                                |
| `inactiveAccounts`         | none    | `deleteAfterDays` (required) and `warnBeforeDays` (`30`, at least 1 and less than `deleteAfterDays`), or `false`: see [inactive accounts](#inactive-accounts)                              |

## Pages

| Key              | Path             | Route name            | Livewire component | Inertia page             | URL                                           |
| ---------------- | ---------------- | --------------------- | ------------------ | ------------------------ | --------------------------------------------- |
| `data-export`    | `account/export` | `auth.account.export` | `DataExport`       | `Guardian/DataExport`    | `PrivacyPlugin::get()->getDataExportUrl()`    |
| `delete-account` | `account/delete` | `auth.account.delete` | `DeleteAccount`    | `Guardian/DeleteAccount` | `PrivacyPlugin::get()->getDeleteAccountUrl()` |
| `accept-terms`   | `terms/accept`   | `auth.terms.accept`   | `AcceptTerms`      | `Guardian/AcceptTerms`   | `PrivacyPlugin::get()->getAcceptTermsUrl()`   |

- `data-export` and `delete-account` are listed in the [pages of a logged-in user](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#pages-of-a-logged-in-user): "Export your data" at 70 and "Delete account" at 80, dangerous.
- `accept-terms` is the logged-in requirement `accept-terms`, after `email-verification`.
- The registration form gets the checkbox of the terms in its `register.fields` slot, named `privacy` (the `terms-acceptance` view, the `TermsAcceptance` Inertia slot): see [slots](https://github.com/datalogix/laravel-guardian/blob/main/docs/writing-plugins.md#features-and-pages).

## Events

`Datalogix\GuardianPrivacy\Events\AccountDeleting` and `AccountDeleted` are dispatched before and after each deletion, by the user or of an inactive account, with the `fortress` and the `user`. `AccountDeleting` runs in the transaction of the deletion.

## Account events

| Value                      | Case                     | Security event | Details                           |
| -------------------------- | ------------------------ | -------------- | --------------------------------- |
| `data_exported`            | `DataExported`           | Yes            |                                   |
| `account_deleted`          | `AccountDeleted`         | Yes            |                                   |
| `inactive_account_deleted` | `InactiveAccountDeleted` | Yes            |                                   |
| `terms_accepted`           | `TermsAccepted`          | No             | `documents`: the versions, by key |

The cases are of `PrivacyAccountEvent`. `account_deleted` and `inactive_account_deleted` aren't kept by default, as the account is gone, and go to the e-mail it had. All three security events are sent by default. See [account events](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#account-events) and [security events](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#security-events). The [notifications plugin](https://github.com/datalogix/laravel-guardian-notifications/blob/main/docs/notifications.md) sends them to the user.

## Notifications

| Notification                  | Sent when                                              | Constructor      | Queue                  |
| ----------------------------- | ------------------------------------------------------ | ---------------- | ---------------------- |
| `DataExportReadyNotification` | A queued export is ready                               | `$url`, `$hours` | `guardian.queues.mail` |
| `InactiveAccountNotification` | `warnBeforeDays` before an inactive account is deleted | `$days`, `$url`  | `guardian.queues.mail` |

See [changing a notification](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#changing-a-notification). One in place of `InactiveAccountNotification` must extend it, or its warnings don't count.

## Configuration

| Key (`guardian-privacy`)       | Default                      |                                                                                                      |
| ------------------------------ | ---------------------------- | ---------------------------------------------------------------------------------------------------- |
| `data_export.disk`             | `null`                       | Disk of the queued files, the default one if `null` (`GUARDIAN_DATA_EXPORT_DISK`). Use a private one |
| `data_export.expire_hours`     | `24`                         | How long their link works (`GUARDIAN_DATA_EXPORT_EXPIRE_HOURS`)                                      |
| `tables.terms_acceptances`     | `guardian_terms_acceptances` | Table of the acceptances. Don't rename it or the columns after migrating                             |
| `columns.last_active_at`       | `last_active_at`             | Column of when the user was last active                                                              |
| `columns.inactivity_warned_at` | `inactivity_warned_at`       | Column of when it was warned                                                                         |
| `columns.anonymized_at`        | `anonymized_at`              | Column of when it was anonymized                                                                     |

## Publishing

It publishes with [the tags of Guardian](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing), plus `guardian-privacy-config` and `guardian-privacy-lang`.
