<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to an organization's owners when an invoice payment fails, once per
 * invoice. Queued, so one failing recipient does not fail the webhook and mail
 * the others again. `$line` and `$subject` replace the usual texts. It carries
 * a name, a date and those texts only: queued arguments are stored in `jobs`
 * and `failed_jobs`, and no Stripe data belongs there.
 */
final class PaymentFailedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $organizationName,
        private readonly ?CarbonImmutable $nextAttemptAt,
        private readonly ?string $line = null,
        private readonly ?string $subject = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User
            ? $notifiable->channelsFor(self::class, ['mail', 'database'])
            : ['mail'];
    }

    /**
     * The in-app row is written inside the webhook, where the organization is
     * bound: OrganizationDatabaseChannel stamps it from the ambient context, and
     * a queue worker has none, which would store a row no inbox shows.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    /**
     * The row the in-app inbox renders.
     *
     * @return array<string, string>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => $this->subject ?? __('ui.billing.payment_failed.subject', ['organization' => $this->organizationName]),
            'url' => route('organization-billing.show'),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject($this->subject ?? __('ui.billing.payment_failed.subject', ['organization' => $this->organizationName]))
            ->line($this->line ?? __('ui.billing.payment_failed.line', ['organization' => $this->organizationName]));

        if ($this->nextAttemptAt instanceof CarbonImmutable) {
            $message->line(__('ui.billing.payment_failed.next_attempt', ['date' => $this->nextAttemptAt->toFormattedDateString()]));
        }

        return $message->action(__('ui.billing.payment_failed.action'), route('organization-billing.show'));
    }
}
