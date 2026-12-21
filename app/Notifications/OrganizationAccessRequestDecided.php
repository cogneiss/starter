<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

final class OrganizationAccessRequestDecided extends Notification
{
    use Queueable;

    public function __construct(private readonly string $organizationName, private readonly bool $approved) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, string>
     */
    public function toDatabase(User $notifiable): array
    {
        return [
            'title' => __($this->approved ? 'ui.access_requests.approved_notification' : 'ui.access_requests.rejected_notification', ['organization' => $this->organizationName]),
            'url' => route('dashboard'),
        ];
    }
}
