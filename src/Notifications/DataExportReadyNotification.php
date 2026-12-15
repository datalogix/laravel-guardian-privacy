<?php

namespace Datalogix\GuardianPrivacy\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DataExportReadyNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $url,
        public readonly int $hours,
    ) {
        $this->locale(app()->getLocale());
        $this->onConnection(config('guardian.queues.mail.connection'));
        $this->onQueue(config('guardian.queues.mail.queue'));
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your account data is ready'))
            ->greeting(__('Hello!'))
            ->line(__('The copy of the data of your account you asked for is ready.'))
            ->action(__('Download my data'), $this->url)
            ->line(__('The link works for :count hours, while you are logged in.', ['count' => $this->hours]));
    }
}
