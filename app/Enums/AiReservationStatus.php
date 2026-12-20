<?php

declare(strict_types=1);

namespace App\Enums;

enum AiReservationStatus: string
{
    case Held = 'held';
    case Settled = 'settled';
    case Released = 'released';
}
