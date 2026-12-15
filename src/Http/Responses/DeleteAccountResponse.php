<?php

namespace Datalogix\GuardianPrivacy\Http\Responses;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Routing\Redirector;
use Datalogix\Guardian\Support\Status;
use Illuminate\Contracts\Support\Responsable;

class DeleteAccountResponse implements Responsable
{
    public function toResponse($request)
    {
        Status::flash('Your account was deleted.', 'success');

        return Redirector::redirect(Guardian::getLoginFeature()->getUrl());
    }
}
