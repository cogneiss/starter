<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

final class WaitlistApproved extends Notification
{
    public const int LINK_DAYS = 7;

    public function __construct(private readonly string $email) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $link = URL::temporarySignedRoute('register', now()->addDays(self::LINK_DAYS), ['email' => $this->email]);

        return (new MailMessage)
            ->subject(__('You are off the waitlist'))
            ->line(__('Your spot is ready. Use the button below to create your account.'))
            ->action(__('Create account'), $link)
            ->line(__('This link expires in :days days.', ['days' => self::LINK_DAYS]))
            ->line(__('If you did not ask to join the waitlist, you can ignore this email.'));
    }
}
