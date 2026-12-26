<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Data\ApiTokenRiskData;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The daily list of API tokens worth a look, mailed to platform admins. It
 * names organizations, tokens and reasons, never a token value.
 */
final class ApiRiskDigest extends Notification
{
    /**
     * @param  list<ApiTokenRiskData>  $risks
     */
    public function __construct(private readonly array $risks) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(__('ui.api_risk.digest.subject'))
            ->line(__('ui.api_risk.digest.intro'));

        foreach ($this->risks as $risk) {
            $message->line(__('ui.api_risk.digest.row', [
                'organization' => $this->escape($risk->organizationName),
                'token' => $this->escape($risk->tokenName),
                'rating' => __('ui.api_risk.rating.'.$risk->rating->value),
                'reasons' => collect($risk->reasons)->map(fn (string $key): string => __('ui.'.$key))->implode(', '),
            ]));
        }

        return $message;
    }

    /**
     * Customer-controlled text must not turn into a link or an image in a mail
     * that platform admins read.
     */
    private function escape(string $text): string
    {
        return (string) preg_replace('/([\\\\`*_{}\[\]()<>#!|~])/', '\\\\$1', $text);
    }
}
