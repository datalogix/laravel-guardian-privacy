<?php

namespace Datalogix\GuardianPrivacy\Framework\Inertia\Controllers;

use Datalogix\Guardian\Framework\Inertia\Controllers\PageController;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Routing\Redirector;
use Datalogix\GuardianPrivacy\Actions\AcceptTerms as AcceptTermsAction;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AcceptTermsController extends PageController
{
    protected static function page(): string
    {
        return 'accept-terms';
    }

    public function __invoke(Request $request)
    {
        $user = Guardian::user();

        if (! $user instanceof Model || ! PrivacyPlugin::get()->needsToAcceptTerms($user)) {
            return Redirector::redirectIntended();
        }

        return $this->render($request);
    }

    protected function props(Request $request): array
    {
        $user = Guardian::user();
        $plugin = PrivacyPlugin::get();

        return [
            'documents' => $user instanceof Model ? $plugin->getTermsDocumentsArray($plugin->getPendingTermsDocuments($user)) : [],
            'logoutUrl' => Guardian::getLogoutUrl(),
        ];
    }

    /**
     * @return mixed
     */
    public function submit(Request $request)
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return back();
        }

        $action = app(AcceptTermsAction::class);
        $action($user, $request->validate($action::rules()));

        return $this->respond(PrivacyPlugin::get()->getAcceptTermsFeature()->makeResponse(), $request);
    }
}
