<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

final class OrganizationDomainVerificationLost extends Notification
{
    use Queueable;

    public function __construct(private readonly string $domain) {}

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
            'title' => __('ui.organization_domains.lost_notification', ['domain' => $this->domain]),
            'url' => route('organization-domain.index'),
        ];
    }
}
