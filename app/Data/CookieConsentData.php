<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\CookieConsentChoice;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('CookieConsent')]
final class CookieConsentData extends Data
{
    public function __construct(
        public bool $required,
        public ?CookieConsentChoice $choice,
    ) {}
}
