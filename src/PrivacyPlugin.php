<?php

namespace Datalogix\GuardianPrivacy;

use BackedEnum;
use Closure;
use Datalogix\Guardian\AbstractPlugin;
use Datalogix\Guardian\Enums\Framework;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPrivacy\Exceptions\PrivacyConfigurationException;
use Datalogix\GuardianPrivacy\Features\AcceptTermsFeature;
use Datalogix\GuardianPrivacy\Features\DataExportFeature;
use Datalogix\GuardianPrivacy\Features\DeleteAccountFeature;
use Datalogix\GuardianPrivacy\Framework\Inertia\Controllers\AcceptTermsController;
use Datalogix\GuardianPrivacy\Framework\Inertia\Controllers\DataExportController;
use Datalogix\GuardianPrivacy\Framework\Inertia\Controllers\DeleteAccountController;
use Datalogix\GuardianPrivacy\Framework\Livewire\Pages\AcceptTerms;
use Datalogix\GuardianPrivacy\Framework\Livewire\Pages\DataExport;
use Datalogix\GuardianPrivacy\Framework\Livewire\Pages\DeleteAccount;
use Datalogix\GuardianPrivacy\Http\Middleware\EnsureTermsAccepted;
use Datalogix\GuardianPrivacy\Support\Auth\TermsAcceptances;
use Datalogix\GuardianPrivacy\Support\Prunables\DataExportsPrunable;
use Datalogix\GuardianPrivacy\Support\Prunables\InactiveAccountsPrunable;
use Datalogix\GuardianPrivacy\Support\Terms\AcceptedTerms;
use Datalogix\GuardianPrivacy\Support\Terms\TermsDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

/**
 * The pages where logged-in users take their data or delete their account, and accept the terms, for a
 * fortress: one instance each, made with `PrivacyPlugin::make(...)`. The data export and the account deletion
 * are on as soon as the plugin is added: `dataExport: false` or `deleteAccount: false` turns one off. The
 * terms are asked for once `acceptTerms` lists their documents. The options prefixed by their name configure each one.
 */
class PrivacyPlugin extends AbstractPlugin
{
    protected ?Closure $dataExportCollector = null;

    protected bool $dataExportQueued = false;

    protected ?Closure $accountDeleter = null;

    /**
     * @var array<string, TermsDocument>
     */
    protected array $termsDocuments = [];

    /**
     * @var array{deleteAfterDays: int, warnBeforeDays: int}|null
     */
    protected ?array $inactiveAccounts = null;

    public function getId(): string
    {
        return 'privacy';
    }

    protected function setUp(Fortress $fortress): void
    {
        Guardian::registerPages(Framework::Livewire, [
            'data-export' => DataExport::class,
            'delete-account' => DeleteAccount::class,
            'accept-terms' => AcceptTerms::class,
        ]);
        Guardian::registerPages(Framework::Inertia, [
            'data-export' => DataExportController::class,
            'delete-account' => DeleteAccountController::class,
            'accept-terms' => AcceptTermsController::class,
        ]);

        $fortress->features([DataExportFeature::class, DeleteAccountFeature::class, AcceptTermsFeature::class]);

        $this->getDataExportFeature()->configure();
        $this->getDeleteAccountFeature()->configure();

        $fortress
            ->authenticatedPage('data-export', 'Export your data', order: 70)
            ->authenticatedPage('delete-account', 'Delete account', order: 80, isDangerous: true)
            ->prunable('data-exports', DataExportsPrunable::class, fn (): bool => $this->shouldQueueDataExport())
            ->sendsEmailsWhen('data-export', fn (): bool => $this->shouldQueueDataExport())
            // Right after logging in or registering, then on each page: a new version is asked for while logged in.
            ->authenticatedRequirement(
                'accept-terms',
                fn (mixed $user): bool => $user instanceof Model && $this->needsToAcceptTerms($user),
                fn (): ?string => $this->getAcceptTermsUrl(),
                after: 'email-verification',
            )
            ->slot(
                'register.fields',
                'privacy',
                // Registered under `guardian::` by the service provider, which Larastan doesn't boot.
                livewire: fn () => $this->hasTerms() ? view('guardian::terms-acceptance', ['documents' => $this->getTermsDocumentsArray(), 'versions' => $this->getTermsVersionsValue()])->render() : '', // @phpstan-ignore argument.type
                inertia: 'TermsAcceptance',
            )
            ->pageProps('register', 'privacy', fn (): array => ['termsDocuments' => $this->getTermsDocumentsArray(), 'termsVersions' => $this->getTermsVersionsValue()])
            ->migration(dirname(__DIR__).'/database/migrations/2026_01_01_001000_create_terms_acceptances_table.php', fn (): bool => $this->hasTerms())
            ->migration(dirname(__DIR__).'/database/migrations/2026_01_01_001001_add_inactivity_columns_to_users_table.php', fn (): bool => $this->deletesInactiveAccounts())
            ->prunable('inactive-accounts', InactiveAccountsPrunable::class, fn (): bool => $this->deletesInactiveAccounts())
            ->sendsEmailsWhen('inactive-accounts', fn (): bool => $this->deletesInactiveAccounts());
    }

    public function validate(Fortress $fortress): void
    {
        if ($this->inactiveAccounts !== null && ($this->inactiveAccounts['warnBeforeDays'] < 1 || $this->inactiveAccounts['warnBeforeDays'] >= $this->inactiveAccounts['deleteAfterDays'])) {
            throw PrivacyConfigurationException::invalidInactiveAccounts($fortress->getId());
        }

        foreach ($this->hasTerms() ? $this->termsDocuments : [] as $document) {
            if (($problem = $document->problem()) !== null) {
                throw PrivacyConfigurationException::invalidTermsDocument($fortress->getId(), $document->key, $problem);
            }
        }

        foreach (['deleteAccount' => $this->getDeleteAccountFeature(), 'dataExport' => $this->getDataExportFeature()] as $name => $feature) {
            if ($feature->isEnabled()) {
                $fortress->ensurePasswordConfirmation($name);
            }
        }
    }

    /**
     * Only what is passed changes: calling it again keeps the rest. `dataExportUsing` adds the data of the
     * application: fn ($user, $fortress) => ['orders' => ...]; with `dataExportQueue`, the file is made in
     * the queue and its link sent by e-mail. `deleteAccountUsing` replaces `$user->delete()`, to anonymize
     * the user or delete its data too. Both ask for the password to be confirmed first. `acceptTerms` lists the
     * documents users accept, by key: ['terms-of-use' => ['label' => ..., 'version' => ..., 'content' => ...,
     * 'url' => ...]]. Changing the version of one asks every user to accept it again, and `false` stops asking.
     * `inactiveAccounts` deletes the accounts nobody used for `deleteAfterDays`, warned `warnBeforeDays` (30)
     * before by e-mail: ['deleteAfterDays' => 365, 'warnBeforeDays' => 30], or `false` to stop.
     *
     * @param  string|Closure|array<int, string>|false|null  $dataExportRouteAction
     * @param  list<string>|null  $dataExportAliases
     * @param  string|Closure|array<int, string>|false|null  $deleteAccountRouteAction
     * @param  list<string>|null  $deleteAccountAliases
     * @param  array<string, TermsDocument|array{label?: string, version?: string|Closure, url?: string|Closure, content?: string|Closure}>|false|null  $acceptTerms
     * @param  string|Closure|array<int, string>|false|null  $acceptTermsRouteAction
     * @param  list<string>|null  $acceptTermsAliases
     * @param  array{deleteAfterDays?: int, warnBeforeDays?: int}|false|null  $inactiveAccounts
     */
    public function configure(
        ?bool $dataExport = null,
        string|Closure|array|false|null $dataExportRouteAction = null,
        ?string $dataExportRouteSlug = null,
        ?string $dataExportRouteName = null,
        string|Closure|null $dataExportResponse = null,
        int|false|null $dataExportMaxAttempts = null,
        BackedEnum|string|null $dataExportLayout = null,
        ?array $dataExportAliases = null,
        ?Closure $dataExportUsing = null,
        ?bool $dataExportQueue = null,
        ?bool $deleteAccount = null,
        string|Closure|array|false|null $deleteAccountRouteAction = null,
        ?string $deleteAccountRouteSlug = null,
        ?string $deleteAccountRouteName = null,
        string|Closure|null $deleteAccountResponse = null,
        int|false|null $deleteAccountMaxAttempts = null,
        BackedEnum|string|null $deleteAccountLayout = null,
        ?array $deleteAccountAliases = null,
        ?Closure $deleteAccountUsing = null,
        array|false|null $acceptTerms = null,
        string|Closure|array|false|null $acceptTermsRouteAction = null,
        ?string $acceptTermsRouteSlug = null,
        ?string $acceptTermsRouteName = null,
        string|Closure|null $acceptTermsResponse = null,
        int|false|null $acceptTermsMaxAttempts = null,
        BackedEnum|string|null $acceptTermsLayout = null,
        ?array $acceptTermsAliases = null,
        array|false|null $inactiveAccounts = null,
    ): static {
        $this->configureFeature($this->getDataExportFeature(), $dataExport, $dataExportRouteAction, $dataExportRouteSlug, $dataExportRouteName, $dataExportResponse, $dataExportMaxAttempts, $dataExportLayout, $dataExportAliases);
        $this->configureFeature($this->getDeleteAccountFeature(), $deleteAccount, $deleteAccountRouteAction, $deleteAccountRouteSlug, $deleteAccountRouteName, $deleteAccountResponse, $deleteAccountMaxAttempts, $deleteAccountLayout, $deleteAccountAliases);

        $this->dataExportCollector = $dataExportUsing ?? $this->dataExportCollector;
        $this->dataExportQueued = $dataExportQueue ?? $this->dataExportQueued;
        $this->accountDeleter = $deleteAccountUsing ?? $this->accountDeleter;

        if ($acceptTerms !== null) {
            $this->termsDocuments = [];

            foreach ($acceptTerms ?: [] as $key => $document) {
                $this->termsDocuments[$key] = $document instanceof TermsDocument ? $document : TermsDocument::from($key, $document);
            }
        }

        if ($inactiveAccounts !== null) {
            $this->inactiveAccounts = $inactiveAccounts === false ? null : [
                'deleteAfterDays' => (int) ($inactiveAccounts['deleteAfterDays'] ?? 0),
                'warnBeforeDays' => (int) ($inactiveAccounts['warnBeforeDays'] ?? 30),
            ];
        }

        $this->configureFeature($this->getAcceptTermsFeature(), $acceptTerms === null ? null : $acceptTerms !== false && $acceptTerms !== [], $acceptTermsRouteAction, $acceptTermsRouteSlug, $acceptTermsRouteName, $acceptTermsResponse, $acceptTermsMaxAttempts, $acceptTermsLayout, $acceptTermsAliases);

        // One checkbox on the registration form, accepting every document.
        if ($this->hasTerms()) {
            $this->fortress->registrationField('terms', [new AcceptedTerms($this)], save: function (Model $user, mixed $value, Fortress $fortress): void {
                // Again, as one may have changed since the form was validated: what is kept was shown.
                Validator::make(['fields' => ['terms' => $value]], ['fields.terms' => [new AcceptedTerms($this)]])->validate();

                if (app(TermsAcceptances::class)->isAvailable()) {
                    app(TermsAcceptances::class)->accept($fortress, $user, $this->getTermsDocuments());
                }
            });
        } else {
            $this->fortress->withoutRegistrationField('terms');
        }

        return $this;
    }

    public function getDataExportFeature(): DataExportFeature
    {
        return $this->fortress->getFeature(DataExportFeature::class);
    }

    public function getDataExportCollector(): ?Closure
    {
        return $this->dataExportCollector;
    }

    public function shouldQueueDataExport(): bool
    {
        return $this->getDataExportFeature()->isEnabled() && $this->dataExportQueued;
    }

    public function getDataExportUrl(): ?string
    {
        return $this->getDataExportFeature()->getUrl();
    }

    public function getDeleteAccountFeature(): DeleteAccountFeature
    {
        return $this->fortress->getFeature(DeleteAccountFeature::class);
    }

    public function getAccountDeleter(): ?Closure
    {
        return $this->accountDeleter;
    }

    public function getDeleteAccountUrl(): ?string
    {
        return $this->getDeleteAccountFeature()->getUrl();
    }

    public function getAcceptTermsFeature(): AcceptTermsFeature
    {
        return $this->fortress->getFeature(AcceptTermsFeature::class);
    }

    public function hasTerms(): bool
    {
        return $this->termsDocuments !== [] && $this->getAcceptTermsFeature()->isEnabled();
    }

    /**
     * @return array<string, TermsDocument>
     */
    public function getTermsDocuments(): array
    {
        return $this->hasTerms() ? $this->termsDocuments : [];
    }

    /**
     * The version of each document, by key.
     *
     * @return array<string, string>
     */
    public function getTermsVersions(): array
    {
        return array_map(fn (TermsDocument $document): string => $document->version($this->fortress), $this->getTermsDocuments());
    }

    /**
     * What the registration form sends once its checkbox is ticked: the versions it showed.
     */
    public function getTermsVersionsValue(): string
    {
        return (string) json_encode($this->getTermsVersions());
    }

    /**
     * Those whose current version the user hasn't accepted yet. None before the table of the acceptances is
     * migrated: nothing could be kept.
     *
     * @return array<string, TermsDocument>
     */
    public function getPendingTermsDocuments(Model $user): array
    {
        return array_intersect_key($this->getTermsDocuments(), array_flip(app(TermsAcceptances::class)->pending($user, $this->getTermsVersions())));
    }

    /**
     * As the pages show them, with their content as HTML.
     *
     * @param  array<string, TermsDocument>|null  $documents  Every one without it.
     * @return array<int, array{key: string, label: string, version: string, url: ?string, html: ?string, pdf: ?string}>
     */
    public function getTermsDocumentsArray(?array $documents = null): array
    {
        return array_values(array_map(
            fn (TermsDocument $document): array => $document->toArray($this->fortress, $this->getTermsDocumentFileUrl($document->key)),
            $documents ?? $this->getTermsDocuments(),
        ));
    }

    /**
     * Where a document given as a PDF is served, to be shown inside the page.
     */
    public function getTermsDocumentFileUrl(string $document): ?string
    {
        if (! $this->hasTerms()) {
            return null;
        }

        $name = $this->fortress->generateRouteName($this->getAcceptTermsFeature()->getEndpointName('file'));

        return route($name, ['document' => $document]);
    }

    public function getAcceptTermsUrl(): ?string
    {
        return $this->getAcceptTermsFeature()->getUrl();
    }

    public function needsToAcceptTerms(Model $user): bool
    {
        return $this->getPendingTermsDocuments($user) !== [];
    }

    /**
     * For the application's own routes: the users who haven't accepted the current terms go to accept them.
     */
    public function getTermsMiddleware(): string
    {
        return EnsureTermsAccepted::class.':'.$this->fortress->getId();
    }

    public function deletesInactiveAccounts(): bool
    {
        return $this->inactiveAccounts !== null;
    }

    public function getInactiveDeleteAfterDays(): ?int
    {
        return $this->inactiveAccounts['deleteAfterDays'] ?? null;
    }

    public function getInactiveWarnBeforeDays(): int
    {
        return $this->inactiveAccounts['warnBeforeDays'] ?? 30;
    }
}
