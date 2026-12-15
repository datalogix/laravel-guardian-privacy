<?php

namespace Datalogix\GuardianPrivacy\Framework\Livewire\Pages;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Livewire\Pages\Page;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPrivacy\Actions\ExportUserData;
use Datalogix\GuardianPrivacy\Exceptions\DataExportException;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Illuminate\Database\Eloquent\Model;

class DataExport extends Page
{
    /**
     * @return mixed
     */
    public function submit()
    {
        $user = Guardian::user();

        if (! $user instanceof Model) {
            return;
        }

        try {
            $data = app(ExportUserData::class)($user);
        } catch (PasswordConfirmationException $exception) {
            return Guardian::redirectToPasswordConfirmation($exception, PrivacyPlugin::get()->getDataExportUrl());
        } catch (DataExportException $exception) {
            $this->flashFailure($exception);

            return;
        }

        return PrivacyPlugin::get()->getDataExportFeature()->makeResponse(['data' => $data]);
    }

    protected function getViewData(): array
    {
        return [
            'queued' => PrivacyPlugin::get()->shouldQueueDataExport(),
        ];
    }
}
