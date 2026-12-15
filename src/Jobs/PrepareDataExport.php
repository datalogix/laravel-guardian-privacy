<?php

namespace Datalogix\GuardianPrivacy\Jobs;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianPrivacy\Notifications\DataExportReadyNotification;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Support\Auth\DataExport;
use Datalogix\GuardianPrivacy\Support\Auth\DataExportFiles;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Traits\Localizable;

class PrepareDataExport implements ShouldQueue
{
    use Localizable;
    use Queueable;

    /**
     * Deleted meanwhile, as accounts often are right after exporting their data: nothing to export.
     * Only for one deleted from the table: a soft deleted user is still found, and handle() skips it.
     */
    public bool $deleteWhenMissingModels = true;

    /**
     * Of the request asking for it: the worker's would write the file and the mail in another language.
     */
    public string $locale;

    /**
     * @param  Model&Authenticatable  $user
     */
    public function __construct(
        public Model $user,
        public string $fortressId,
    ) {
        $this->locale = app()->getLocale();
        $this->onConnection(config('guardian.queues.mail.connection'));
        $this->onQueue(config('guardian.queues.mail.queue'));
    }

    public function handle(DataExport $export, DataExportFiles $files): void
    {
        $this->withLocale($this->locale, function () use ($export, $files): void {
            // Queued before its fortress was removed: there is nothing to export it from.
            $fortress = rescue(fn (): Fortress => Guardian::getFortress($this->fortressId), report: false);

            if (! $fortress) {
                return;
            }

            // Soft deleted, or no longer let in, since it was asked for: its data is not to be sent anymore.
            if ((method_exists($this->user, 'trashed') && $this->user->trashed()) || $fortress->cannotAccess($this->user)) {
                return;
            }

            $id = $files->store($this->user, $export->collect($fortress, $this->user));
            $hours = DataExportFiles::expireHours();

            $url = URL::temporarySignedRoute(
                $fortress->generateRouteName(PrivacyPlugin::for($fortress)->getDataExportFeature()->getEndpointName('download')),
                now()->addHours($hours),
                ['export' => $id],
            );

            // Kept until it expires all the same: the application may tell the user another way.
            if (UserAttributes::canReceiveMail($this->user)) {
                // canReceiveMail() checked that it has notify().
                $this->user->notify(app(DataExportReadyNotification::class, ['url' => $url, 'hours' => $hours])); // @phpstan-ignore method.notFound
            }
        });
    }
}
