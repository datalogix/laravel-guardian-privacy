<?php

namespace Datalogix\GuardianPrivacy\Features;

use Datalogix\Guardian\Features\Feature;
use Datalogix\GuardianPrivacy\Http\Controllers\DataExportDownloadController;
use Datalogix\GuardianPrivacy\Http\Responses\DataExportResponse;
use Illuminate\Support\Facades\Route;

class DataExportFeature extends Feature
{
    protected function defaultRouteSlug(): string
    {
        return 'account/export';
    }

    protected function defaultRouteName(): string
    {
        return 'auth.account.export';
    }

    protected function defaultResponse(): string
    {
        return DataExportResponse::class;
    }

    protected function defaultMaxAttempts(): int|false
    {
        return 3;
    }

    public function usesAuthenticatedLayout(): bool
    {
        return true;
    }

    protected function page(): string
    {
        return 'data-export';
    }

    public function registerRoutes(): void
    {
        $middleware = $this->fortress->getAuthenticatedMiddleware(allowing: ['accept-terms']);

        // The password is confirmed before the page too, not only by the action on submit.
        $this->registerPageRoute($this->getRouteSlug(), array_filter([...$middleware, $this->fortress->getPasswordConfirmationMiddleware()]));

        // Without the password confirmation: the link of the e-mail may be opened long after it.
        Route::get($this->getRouteSlug().'/download/{export}', DataExportDownloadController::class)
            ->middleware([...$middleware, 'signed'])
            ->name($this->getEndpointName('download'));
    }
}
