<?php

namespace Datalogix\GuardianPrivacy\Http\Responses;

use Datalogix\Guardian\Support\Routing\Redirector;
use Illuminate\Contracts\Support\Responsable;

class AcceptTermsResponse implements Responsable
{
    public function toResponse($request)
    {
        return Redirector::redirectIntended();
    }
}
