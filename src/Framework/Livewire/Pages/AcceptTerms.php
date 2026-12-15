<?php

namespace Datalogix\GuardianPrivacy\Framework\Livewire\Pages;

use Datalogix\Guardian\Framework\Livewire\Pages\Page;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Routing\Redirector;
use Datalogix\GuardianPrivacy\Actions\AcceptTerms as AcceptTermsAction;
use Datalogix\GuardianPrivacy\Exceptions\TermsChangedException;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Support\Terms\TermsDocument;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

class AcceptTerms extends Page
{
    /**
     * Whether each document left to accept is ticked, by key.
     *
     * @var array<string, bool>
     */
    public array $accepted = [];

    /**
     * The version of each document the page shows, by key.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $versions = [];

    /**
     * @return void
     */
    public function mount()
    {
        $user = Guardian::user();
        $pending = $user instanceof Model ? PrivacyPlugin::get()->getPendingTermsDocuments($user) : [];

        if ($pending === []) {
            Redirector::redirectIntended();
        }

        $this->accepted = array_fill_keys(array_keys($pending), false);
        $this->versions = array_map(fn (TermsDocument $document): string => $document->version(Guardian::getCurrentOrDefaultFortress()), $pending);
    }

    /**
     * @return mixed
     */
    public function submit()
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return;
        }

        $action = app(AcceptTermsAction::class);
        $data = $this->validate($action::rules());

        try {
            $action($user, $data);
        } catch (TermsChangedException $exception) {
            // The page shows it again, as it is now.
            $this->flashFailure($exception);

            return Redirector::redirect(PrivacyPlugin::get()->getAcceptTermsUrl());
        }

        return PrivacyPlugin::get()->getAcceptTermsFeature()->makeResponse();
    }

    protected function getViewData(): array
    {
        $user = Guardian::user();
        $plugin = PrivacyPlugin::get();

        return [
            'documents' => $user instanceof Model ? $plugin->getTermsDocumentsArray($plugin->getPendingTermsDocuments($user)) : [],
        ];
    }
}
