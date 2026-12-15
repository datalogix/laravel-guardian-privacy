<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Enums;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Registries\EventTypes;
use Datalogix\GuardianPrivacy\Enums\PrivacyAccountEvent;

test('the types of the plugin are registered', function () {
    $types = app(EventTypes::class);

    expect($types->getAccountEvent('data_exported'))->toBe(PrivacyAccountEvent::DataExported);
    expect($types->accountEventFrom('account_deleted'))->toBe(PrivacyAccountEvent::AccountDeleted);
});

test('deletions are not kept by default', function () {
    expect(PrivacyAccountEvent::DataExported->isKeptByDefault())->toBeTrue();
    expect(PrivacyAccountEvent::AccountDeleted->isKeptByDefault())->toBeFalse();
    expect(PrivacyAccountEvent::InactiveAccountDeleted->isKeptByDefault())->toBeFalse();
});

test('a deletion is not undone by resetting the password', function () {
    expect(PrivacyAccountEvent::AccountDeleted->isRecoverableByPasswordReset())->toBeFalse();
    expect(PrivacyAccountEvent::InactiveAccountDeleted->isRecoverableByPasswordReset())->toBeFalse();
});

test('a deletion for being inactive is caused by the application', function () {
    $event = PrivacyAccountEvent::InactiveAccountDeleted;

    expect($event->isSecurityEvent())->toBeTrue();
    expect($event->isNotifiedByDefault())->toBeTrue();
    expect($event->isCausedByApplication())->toBeTrue();
    expect($event->isKeptByDefault())->toBeFalse();
    expect($event->label())->not->toBe(PrivacyAccountEvent::AccountDeleted->label());
    expect($event->lines())->not->toBeEmpty();
});

test('a data export is undone by resetting the password', function () {
    expect(PrivacyAccountEvent::DataExported->isRecoverableByPasswordReset())->toBeTrue();
});

test('the export and the deletion are security events explaining themselves without an action of their own', function () {
    foreach ([PrivacyAccountEvent::DataExported, PrivacyAccountEvent::AccountDeleted] as $event) {
        expect($event->isSecurityEvent())->toBeTrue($event->value);
        expect($event->label())->not->toBeEmpty($event->value);
        expect($event->describe())->toBe($event->label(), $event->value);
        expect($event->lines())->not->toBeEmpty($event->value);
        expect($event->isNotifiedByDefault())->toBeTrue($event->value);
        expect($event->isCausedByApplication())->toBeFalse($event->value);
        expect($event->action([], Guardian::getCurrentOrDefaultFortress()))->toBeNull($event->value);
    }
});

test('the terms acceptance is not a security event', function () {
    expect(PrivacyAccountEvent::TermsAccepted->isSecurityEvent())->toBeFalse();
    expect(PrivacyAccountEvent::TermsAccepted->isNotifiedByDefault())->toBeFalse();
    expect(PrivacyAccountEvent::TermsAccepted->isKeptByDefault())->toBeTrue();
    expect(PrivacyAccountEvent::TermsAccepted->describe(['documents' => ['terms-of-use' => '2026-11']]))->toBe('You accepted terms-of-use (2026-11)');
});
