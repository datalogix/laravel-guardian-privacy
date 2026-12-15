<?php

namespace Datalogix\GuardianPrivacy\Events;

use Datalogix\Guardian\Fortress;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

class AccountDeleting
{
    use Dispatchable;

    public function __construct(
        public readonly Fortress $fortress,
        public readonly Model $user,
    ) {}
}
