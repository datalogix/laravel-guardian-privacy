<?php

namespace Datalogix\GuardianPrivacy\Http\Controllers;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPrivacy\Support\Auth\DataExportFiles;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataExportDownloadController
{
    /**
     * @return StreamedResponse
     */
    public function __invoke(string $export)
    {
        $user = Guardian::user();
        $files = app(DataExportFiles::class);
        $path = $user instanceof Model ? $files->find($user, $export) : null;

        abort_if($path === null, 404);

        return $files->disk()->download($path, 'account-data-'.now()->format('Y-m-d').'.json', ['Content-Type' => 'application/json']);
    }
}
