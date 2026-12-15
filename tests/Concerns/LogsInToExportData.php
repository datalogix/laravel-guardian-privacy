<?php

namespace Datalogix\GuardianPrivacy\Tests\Concerns;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Illuminate\Support\Facades\Hash;

trait LogsInToExportData
{
    protected function loggedInAndConfirmed(): User
    {
        $user = $this->createUser(['name' => 'Jane', 'email' => 'jane@example.com', 'password' => Hash::make('secret123')]);
        $this->actingAs($user);
        Guardian::markPasswordConfirmed();

        return $user;
    }
}
