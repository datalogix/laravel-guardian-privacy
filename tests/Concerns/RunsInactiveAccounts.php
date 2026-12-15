<?php

namespace Datalogix\GuardianPrivacy\Tests\Concerns;

use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianPrivacy\PrivacyPlugin;
use Datalogix\GuardianPrivacy\Support\Auth\InactiveAccounts;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\SentMessage;

trait RunsInactiveAccounts
{
    protected function inactiveFor(int $days, array $attributes = []): User
    {
        return $this->createUser(['last_active_at' => now()->subDays($days), ...$attributes]);
    }

    protected function runInactiveAccounts(): int
    {
        return app(InactiveAccounts::class)->run(PrivacyPlugin::get()->getFortress());
    }

    /**
     * The addresses warned, one for each e-mail sent: not faked, as only a warning sent counts.
     *
     * @return array<int, string>
     */
    protected function warnedEmails(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()
            ->map(fn (SentMessage $message): string => $message->getEnvelope()->getRecipients()[0]->getAddress())
            ->all();
    }
}
