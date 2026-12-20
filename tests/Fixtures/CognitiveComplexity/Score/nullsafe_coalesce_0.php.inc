<?php

function lenient(?object $user, array $options) {
    $name = $user?->profile?->name; // +0, the nullsafe operator is shorthand
    $mode = $options['mode'] ?? 'plain'; // +0, so is null coalescing
    $options['x'] ??= 1; // +0

    return $name ?? $mode;
}
