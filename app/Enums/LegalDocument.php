<?php

declare(strict_types=1);

namespace App\Enums;

enum LegalDocument: string
{
    case Terms = 'terms';
    case Privacy = 'privacy';
}
