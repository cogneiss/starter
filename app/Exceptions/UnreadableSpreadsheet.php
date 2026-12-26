<?php

declare(strict_types=1);

namespace App\Exceptions;

use LogicException;
use Throwable;

/**
 * An uploaded spreadsheet could not be read: it is corrupt, not a workbook at
 * all, or it expands past the size a file of that kind may reach.
 */
final class UnreadableSpreadsheet extends LogicException
{
    public static function corrupt(?Throwable $previous = null): self
    {
        return new self('The spreadsheet could not be read.', previous: $previous);
    }

    public static function tooLarge(): self
    {
        return new self('The spreadsheet expands past the allowed size.');
    }

    public static function tooManyRows(): self
    {
        return new self('The spreadsheet has more rows than allowed.');
    }
}
