<?php

namespace Datalogix\GuardianPrivacy;

use Datalogix\Guardian\Events\CollectingUserData;
use Datalogix\Guardian\Events\ForgettingUserData;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Plugins\RegistersPluginFiles;
use Datalogix\GuardianPrivacy\Commands\InactiveAccountsCommand;
use Datalogix\GuardianPrivacy\Enums\PrivacyAccountEvent;
use Datalogix\GuardianPrivacy\Notifications\InactiveAccountNotification;
use Datalogix\GuardianPrivacy\Support\Auth\DataExportFiles;
use Datalogix\GuardianPrivacy\Support\Auth\InactiveAccounts;
use Datalogix\GuardianPrivacy\Support\Auth\TermsAcceptances;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class PrivacyServiceProvider extends ServiceProvider
{
    use RegistersPluginFiles;

    public function register(): void
    {
        $this->registerPluginFiles('guardian-privacy', dirname(__DIR__));

        $this->app->scoped(TermsAcceptances::class);

        Guardian::registerAccountEvents(PrivacyAccountEvent::class);
    }

    public function boot(): void
    {
        Event::listen(CollectingUserData::class, function (CollectingUserData $event): void {
            if (($acceptances = app(TermsAcceptances::class)->list($event->user)) !== []) {
                $event->addSection('terms_acceptances', $acceptances);
            }
        });

        // The data of the application, after what Guardian and the other plugins keep.
        Event::listen(CollectingUserData::class, function (CollectingUserData $event): void {
            $using = PrivacyPlugin::tryFor($event->fortress)?->getDataExportCollector();

            foreach ($using instanceof \Closure ? (array) $using($event->user, $event->fortress) : [] as $section => $data) {
                $event->addSection($section, $data);
            }
        });

        // Any request of a logged-in user counts as using the account, on the routes of the application too,
        // and with any guard of the same model: the account is the same.
        Event::listen(Authenticated::class, function (Authenticated $event): void {
            if ($event->user instanceof Model && app(InactiveAccounts::class)->tracks($event->user)) {
                app(InactiveAccounts::class)->touch($event->user);
            }
        });

        // Laravel tells that only of the guards with a session: not of those with a token, like the ones of an API.
        Event::listen(RequestHandled::class, fn () => app(InactiveAccounts::class)->touchAuthenticated());

        // Only a warning sent counts: one that fails, on dispatching or in the queue, is sent again by the next prune.
        Event::listen(NotificationSent::class, function (NotificationSent $event): void {
            if ($event->notification instanceof InactiveAccountNotification && $event->notifiable instanceof Model) {
                app(InactiveAccounts::class)->markWarned($event->notifiable, $event->notification->lastActiveAt);
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([InactiveAccountsCommand::class]);
        }

        Event::listen(ForgettingUserData::class, function (ForgettingUserData $event): void {
            if (! $event->secretsOnly) {
                app(DataExportFiles::class)->forget($event->user);
                app(TermsAcceptances::class)->forget($event->user);
            }
        });
    }
}
