<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Points at the exports page, not at the file: the signed download link there
 * is minted fresh on every visit, so this notification never goes stale.
 */
final class OrganizationExportReady extends Notification
{
    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, string>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => __('ui.organization_export.ready_notification'),
            'url' => route('organization-export.index'),
        ];
    }
}
