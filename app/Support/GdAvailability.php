<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Whether the GD image extension is loaded. A class of its own so a test can
 * bind `new GdAvailability(false)` instead of shadowing a global function.
 */
final readonly class GdAvailability
{
    public function __construct(private ?bool $available = null) {}

    public function isAvailable(): bool
    {
        return $this->available ?? function_exists('imagecreatefromstring');
    }
}
