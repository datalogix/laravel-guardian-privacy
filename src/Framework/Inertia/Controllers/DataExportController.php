<?php

namespace Datalogix\GuardianPrivacy\Framework\Inertia\Controllers;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Framework\Inertia\Controllers\PageController;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPrivacy\Actions\ExportUserData;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class DataExportController extends PageController
{
    protected static function page(): string
    {
        return 'data-export';
    }

    protected function props(Request $request): array
    {
        return [
            'queued' => PrivacyPlugin::get()->shouldQueueDataExport(),
            // The download is a plain form post, not an Inertia visit, so it carries its own token.
            'csrfToken' => csrf_token(),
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

        try {
            $data = app(ExportUserData::class)($user);
        } catch (PasswordConfirmationException $exception) {
            return Guardian::redirectToPasswordConfirmation($exception, PrivacyPlugin::get()->getDataExportUrl());
        }

        return $this->respond(PrivacyPlugin::get()->getDataExportFeature()->makeResponse(['data' => $data]), $request);
    }
}
