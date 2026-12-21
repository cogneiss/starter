<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

/**
 * An organization has no free seat. A validation error, so a form shows it
 * beside the field; the write API reads the class to add a stable error code.
 */
final class SeatLimitReached extends ValidationException
{
    public const string CODE = 'seat_limit_reached';

    public static function forSeats(): self
    {
        return self::withMessages(['seats' => __('This organization has no free seats.')]);
    }
}
