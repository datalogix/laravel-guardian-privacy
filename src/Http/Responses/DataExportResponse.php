<?php

namespace Datalogix\GuardianPrivacy\Http\Responses;

use Datalogix\Guardian\Support\Status;
use Illuminate\Contracts\Support\Responsable;
use Symfony\Component\HttpFoundation\Response;

/**
 * The file, or, when it is made in the queue (`data` null), a word that the link is on its way.
 */
class DataExportResponse implements Responsable
{
    /**
     * @param  array<string, mixed>|null  $data
     */
    public function __construct(
        protected ?array $data,
    ) {}

    public function toResponse($request): ?Response
    {
        if ($this->data === null) {
            Status::flash('We are preparing your data. You will get an e-mail with a link to download it.', 'success');

            return null;
        }

        return response()->streamDownload(
            fn (): int => print (json_encode($this->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'account-data-'.now()->format('Y-m-d').'.json',
            ['Content-Type' => 'application/json'],
        );
    }
}
