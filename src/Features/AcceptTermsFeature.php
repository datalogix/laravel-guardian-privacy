<?php

namespace Datalogix\GuardianPrivacy\Features;

use Datalogix\Guardian\Features\Feature;
use Datalogix\GuardianPrivacy\Http\Controllers\TermsDocumentFileController;
use Datalogix\GuardianPrivacy\Http\Responses\AcceptTermsResponse;
use Illuminate\Support\Facades\Route;

class AcceptTermsFeature extends Feature
{
    protected function defaultRouteSlug(): string
    {
        return 'terms/accept';
    }

    protected function defaultRouteName(): string
    {
        return 'auth.terms.accept';
    }

    protected function defaultResponse(): string
    {
        return AcceptTermsResponse::class;
    }

    protected function defaultMaxAttempts(): int|false
    {
        return false;
    }

    protected function page(): string
    {
        return 'accept-terms';
    }

    public function registerRoutes(): void
    {
        $this->registerPageRoute($this->getRouteSlug(), $this->fortress->getAuthenticatedMiddleware());

        // Open to guests too: the registration links them.
        Route::get($this->getRouteSlug().'/{document}.pdf', TermsDocumentFileController::class)
            ->name($this->getEndpointName('file'));
    }
}
