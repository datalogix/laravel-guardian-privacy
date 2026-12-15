<?php

namespace Datalogix\GuardianPrivacy\Framework\Livewire\Pages;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Livewire\Pages\Page;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPrivacy\Actions\DeleteAccount as DeleteAccountAction;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Illuminate\Database\Eloquent\Model;

class DeleteAccount extends Page
{
    public string $confirmation = '';

    /**
     * @return mixed
     */
    public function submit()
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return;
        }

        $action = app(DeleteAccountAction::class);
        $data = $this->validate($action::rules());

        try {
            $action($user, $data);
        } catch (PasswordConfirmationException $exception) {
            return Guardian::redirectToPasswordConfirmation($exception, PrivacyPlugin::get()->getDeleteAccountUrl());
        }

        return PrivacyPlugin::get()->getDeleteAccountFeature()->makeResponse();
    }

    protected function getViewData(): array
    {
        $user = Guardian::user();

        return [
            'confirmationValue' => $user instanceof Model ? DeleteAccountAction::confirmationFor($user) : '',
        ];
    }
}
