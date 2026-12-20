<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('HelpTopic')]
final class HelpTopicData extends Data
{
    public function __construct(
        public string $section,
        public string $page,
    ) {}
}
