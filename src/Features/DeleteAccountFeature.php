<?php

namespace Datalogix\GuardianPrivacy\Features;

use Datalogix\Guardian\Features\Feature;
use Datalogix\GuardianPrivacy\Http\Responses\DeleteAccountResponse;

class DeleteAccountFeature extends Feature
{
    protected function defaultRouteSlug(): string
    {
        return 'account/delete';
    }

    protected function defaultRouteName(): string
    {
        return 'auth.account.delete';
    }

    protected function defaultResponse(): string
    {
        return DeleteAccountResponse::class;
    }

    protected function defaultMaxAttempts(): int|false
    {
        return false;
    }

    public function usesAuthenticatedLayout(): bool
    {
        return true;
    }

    protected function page(): string
    {
        return 'delete-account';
    }

    public function registerRoutes(): void
    {
        // The password is confirmed before the page too, not only by the action on submit.
        $this->registerPageRoute($this->getRouteSlug(), array_filter([
            ...$this->fortress->getAuthenticatedMiddleware(allowing: ['accept-terms']),
            $this->fortress->getPasswordConfirmationMiddleware(),
        ]));
    }
}
