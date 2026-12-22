<?php

declare(strict_types=1);

namespace App\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to an organization's owners shortly before its free trial ends.
 */
final class TrialEndingNotification extends Notification
{
    public function __construct(
        private readonly string $organizationName,
        private readonly CarbonImmutable $trialEndsAt,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $replace = ['organization' => $this->organizationName, 'date' => $this->trialEndsAt->toFormattedDateString()];

        return (new MailMessage)
            ->subject(__('ui.billing.trial_mail_subject', $replace))
            ->line(__('ui.billing.trial_mail_line', $replace))
            ->action(__('ui.billing.trial_mail_action'), route('organization-billing.show'));
    }
}
