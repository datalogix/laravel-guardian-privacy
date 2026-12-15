<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Auth;

use Datalogix\Guardian\Events\CollectingUserData;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianPrivacy\Support\Auth\DataExport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->emailVerification(isRequired: false)]);
});

function exportedUser(): User
{
    return test()->createUser(['name' => 'Jane', 'email' => 'jane@example.com', 'password' => Hash::make('secret123')]);
}

function collectUserData(User $user): array
{
    return app(DataExport::class)->collect(Guardian::getCurrentOrDefaultFortress(), $user);
}

it('gives what guardian keeps and no secret', function () {
    $user = exportedUser();

    $data = collectUserData($user);

    expect($data['account']['name'])->toBe('Jane');
    expect($data['account']['email'])->toBe('jane@example.com');
    expect(array_keys($data))->toBe(['exported_at', 'account']);

    $json = json_encode($data);
    expect($json)->not->toContain($user->password);
});

test('listeners add the data of the application', function () {
    Event::listen(CollectingUserData::class, fn (CollectingUserData $event) => $event->addSection('orders', [['id' => 1]]));

    $data = collectUserData(exportedUser());

    expect($data['orders'])->toBe([['id' => 1]]);
});

it('skips the columns the table lacks in strict mode', function () {
    exportedUser();
    Schema::table('users', fn (Blueprint $table) => $table->dropColumn('name'));
    Model::preventAccessingMissingAttributes();

    try {
        $account = collectUserData(User::firstWhere('email', 'jane@example.com'))['account'];
    } finally {
        Model::preventAccessingMissingAttributes(false);
    }

    expect($account['email'])->toBe('jane@example.com');
    expect($account)->not->toHaveKey('name');
});
