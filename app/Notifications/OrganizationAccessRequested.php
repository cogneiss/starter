<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

final class OrganizationAccessRequested extends Notification
{
    use Queueable;

    public function __construct(private readonly string $requesterName) {}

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
            'title' => __('ui.access_requests.requested_notification', ['name' => $this->requesterName]),
            'url' => route('organization-access-request.index'),
        ];
    }
}
