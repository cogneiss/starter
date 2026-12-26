<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ActivityRisk;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One token that is worth a look, and why. The reasons are keys in the `ui`
 * translation group (without the `ui.` prefix), so the page and the mail each
 * word them in the reader's language.
 */
#[TypeScript('ApiTokenRisk')]
final class ApiTokenRiskData extends Data
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(
        public string $tokenName,
        public string $organizationName,
        public ActivityRisk $rating,
        public array $reasons,
    ) {}
}
