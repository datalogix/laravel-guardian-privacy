<?php

namespace Datalogix\GuardianPrivacy\Tests\Concerns;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;

trait LogsInToDeleteTheAccount
{
    protected function loggedInAndConfirmed(): User
    {
        $user = $this->createUser(['email' => 'me@example.com', 'remember_token' => 'token']);
        $this->actingAs($user);
        Guardian::markPasswordConfirmed();

        return $user;
    }
}
