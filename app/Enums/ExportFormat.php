<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The file formats a list can be exported as, negotiated by the Accept header.
 */
enum ExportFormat: string
{
    case Csv = 'csv';
    case Xlsx = 'xlsx';

    /**
     * The first format whose type the client accepts, CSV first.
     *
     * @param  array<array-key, string>  $accepted
     */
    public static function acceptedBy(array $accepted): ?self
    {
        return array_find(self::cases(), fn (self $format): bool => in_array($format->mime(), $accepted, true));
    }

    public function mime(): string
    {
        return match ($this) {
            self::Csv => 'text/csv',
            self::Xlsx => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        };
    }
}
