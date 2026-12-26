<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\SignupMode;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('PlatformSettings')]
final class PlatformSettingsData extends Data
{
    public function __construct(
        public SignupMode $signup_mode,
        public bool $ai_kill_switch,
        public string $allowed_email_senders,
    ) {}
}
