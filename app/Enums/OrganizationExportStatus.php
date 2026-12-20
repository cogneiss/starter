<?php

declare(strict_types=1);

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('OrganizationExportStatus')]
enum OrganizationExportStatus: string
{
    case Pending = 'pending';
    case Building = 'building';
    case Ready = 'ready';
    case Failed = 'failed';
    case Expired = 'expired';
}
