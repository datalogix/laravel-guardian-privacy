<?php

namespace Datalogix\GuardianPrivacy\Http\Controllers;

use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The PDF of a document, shown inside the page: only one the fortress lists, never another file.
 */
class TermsDocumentFileController
{
    /**
     * @return BinaryFileResponse
     */
    public function __invoke(string $document)
    {
        $path = (PrivacyPlugin::get()->getTermsDocuments()[$document] ?? null)?->pdfPath();

        abort_if($path === null || ! is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$document.'.pdf"',
        ]);
    }
}
