<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Platform setting defaults
|--------------------------------------------------------------------------
|
| What a platform setting reads as while no row exists for it, and while the
| database cannot be reached. Keys match `App\Enums\PlatformSettingKey`.
|
*/

return [
    'defaults' => [
        'signup_mode' => 'open',
        'ai_kill_switch' => false,
        'allowed_email_senders' => '',
    ],

    'cache_seconds' => 60,
];
