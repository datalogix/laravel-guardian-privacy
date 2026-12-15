<?php

namespace Datalogix\GuardianPrivacy\Tests\Feature\Framework\Inertia;

test('the lines of the pages are sent in the language of the request', function () {
    app()->setLocale('pt_BR');

    $translations = $this->inertiaGet('/login')->json('props.translations');

    expect($translations['Log in'])->toBe('Entrar');
    expect($translations['Type :value to confirm'])->toBe('Digite :value para confirmar');
    expect($translations['Delete account'])->toBe('Excluir conta');
});
