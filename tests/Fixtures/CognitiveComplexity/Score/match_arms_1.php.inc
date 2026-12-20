<?php

function arms(int $code) {
    return match ($code) { // +1, once for the whole match, not per arm
        1, 2 => 'low',
        3 => 'mid',
        4 => 'high',
        default => 'none',
    };
}
