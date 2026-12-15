<?php

namespace Datalogix\GuardianPrivacy\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InactiveAccountNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * When the user was last active, as its column has it, once warned: the warning of one active since doesn't count.
     */
    public ?string $lastActiveAt = null;

    public function __construct(
        public readonly int $days,
        public readonly ?string $url,
    ) {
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
        $message = (new MailMessage)
            ->subject(__('Your account will be deleted for inactivity'))
            ->greeting(__('Hello!'))
            ->line(__('Nobody logged in to your account for a long time. It and its data will be deleted in :count days.', ['count' => $this->days]))
            ->line(__('To keep it, just log in before then.'));

        return $this->url !== null ? $message->action(__('Log in'), $this->url) : $message;
    }
}
