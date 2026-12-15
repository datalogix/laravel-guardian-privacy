## Laravel Guardian Privacy

`datalogix/laravel-guardian-privacy` adds the data export (`/account/export`), the account deletion (`/account/delete`), the deletion of inactive accounts and the acceptance of the application's terms to a Guardian fortress (LGPD, GDPR).

- Add it per fortress with `->plugin(PrivacyPlugin::make(...))`. Both pages are on (`dataExport: false`, `deleteAccount: false` turn them off) and need `passwordConfirmation()` (every preset has it).
- Data export: add the application's data with `dataExportUsing` or a listener of Guardian's `CollectingUserData` (`$event->addSection(...)`); `dataExportQueue: true` builds the file in the queue.
- Account deletion: `deleteAccountUsing` to anonymize instead; delete the application's data on `AccountDeleting` or `AccountDeleted`.
- Terms: `acceptTerms` lists the documents by key, each with a `version` and its `content` or `url`; changing a version asks again. Run `php artisan migrate`. The application's own routes check them with Guardian's `getAuthenticatedMiddleware()` (or `PrivacyPlugin::get()->getTermsMiddleware()`).
- `inactiveAccounts: ['deleteAfterDays' => 365, 'warnBeforeDays' => 30]` warns, then deletes, through `guardian:prune` (run `php artisan migrate`; preview with `php artisan guardian:inactive-accounts`).

@verbatim
```php
use Datalogix\GuardianPrivacy\PrivacyPlugin;

Fortress::make()->product()->default()->plugin(PrivacyPlugin::make(
    dataExportQueue: true,
    acceptTerms: ['terms-of-use' => ['label' => 'Terms of use', 'version' => '2026-11', 'content' => resource_path('legal/terms.md')]],
));
```
@endverbatim
