<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The platform-wide settings an admin can change. Each case is the `key` of
 * one `platform_settings` row, and `config/platform.php` holds its default.
 */
enum PlatformSettingKey: string
{
    case SignupMode = 'signup_mode';
    case AiKillSwitch = 'ai_kill_switch';
    case AllowedEmailSenders = 'allowed_email_senders';
}
