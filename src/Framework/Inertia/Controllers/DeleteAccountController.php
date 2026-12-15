<?php

namespace Datalogix\GuardianPrivacy\Framework\Inertia\Controllers;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Inertia\Controllers\PageController;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPrivacy\Actions\DeleteAccount as DeleteAccountAction;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class DeleteAccountController extends PageController
{
    protected static function page(): string
    {
        return 'delete-account';
    }

    protected function props(Request $request): array
    {
        $user = Guardian::user();

        return [
            'confirmationValue' => $user instanceof Model ? DeleteAccountAction::confirmationFor($user) : '',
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

        $action = app(DeleteAccountAction::class);
        $data = $request->validate($action::rules());

        try {
            $action($user, $data);
        } catch (PasswordConfirmationException $exception) {
            return Guardian::redirectToPasswordConfirmation($exception, PrivacyPlugin::get()->getDeleteAccountUrl());
        }

        return $this->respond(PrivacyPlugin::get()->getDeleteAccountFeature()->makeResponse(), $request);
    }
}
