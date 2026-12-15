<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature;

use Datalogix\Guardian\Enums\Identifier;
use Datalogix\Guardian\Exceptions\IdentifierConfigurationException;
use Datalogix\Guardian\Exceptions\PasswordConfirmationConfigurationException;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\FortressRegistry;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

test('validate throws when a page asks for a confirmed password without the page', function (string $name, PrivacyPlugin $plugin) {
    $registry = new FortressRegistry;
    $registry->register(Fortress::make()->id('default')->default()->login()->plugin($plugin));

    expect(fn () => $registry->validate())->toThrow(
        PasswordConfirmationConfigurationException::class,
        PasswordConfirmationConfigurationException::missing('default', $name)->getMessage(),
    );
})->with([
    'deleteAccount' => ['deleteAccount', fn () => PrivacyPlugin::make(dataExport: false)],
    'dataExport' => ['dataExport', fn () => PrivacyPlugin::make(deleteAccount: false)],
]);

test('validate throws missing email column for a queued data export', function () {
    try {
        registryForALoginOnlyTable(PrivacyPlugin::make(dataExportQueue: true))->validate();
        $this->fail('Expected IdentifierConfigurationException to be thrown.');
    } catch (IdentifierConfigurationException $exception) {
        expect($exception->getMessage())->toContain('[email]');
    } finally {
        Schema::dropIfExists('privacy_login_only_users');
    }
});

test('an export made right away does not need an email column', function () {
    $this->expectNotToPerformAssertions();

    try {
        registryForALoginOnlyTable(PrivacyPlugin::make())->validate();
    } finally {
        Schema::dropIfExists('privacy_login_only_users');
    }
});

/**
 * Has the login column but no email column.
 */
function registryForALoginOnlyTable(PrivacyPlugin $plugin): FortressRegistry
{
    Schema::create('privacy_login_only_users', function ($table) {
        $table->id();
        $table->string('login')->unique();
        $table->string('password');
    });

    config()->set('auth.providers.privacy_login_only_users', ['driver' => 'eloquent', 'model' => PrivacyLoginOnlyUser::class]);
    config()->set('auth.guards.login-only', ['driver' => 'session', 'provider' => 'privacy_login_only_users']);

    $registry = new FortressRegistry;
    $registry->register(
        Fortress::make()->id('default')->default()->guard('login-only')->identifierType(Identifier::LoginName)->login()->passwordConfirmation()->plugin($plugin)
    );

    return $registry;
}

class PrivacyLoginOnlyUser extends Model
{
    protected $table = 'privacy_login_only_users';

    protected $guarded = [];
}
