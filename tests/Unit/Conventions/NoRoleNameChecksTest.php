<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/**
 * A role is a bundle an organization can rename or rebuild, so what a person may
 * do is decided by a permission from PermissionCatalog, never by a role's name.
 * The owner identity checks compare against the protected role row, not a
 * string literal, and so do not match.
 */
it('has no role-name literal in a role check under app', function (): void {
    $offenders = [];

    foreach (Finder::create()->files()->in(base_path('app'))->name('*.php') as $file) {
        foreach (explode("\n", $file->getContents()) as $number => $line) {
            if (preg_match('/hasAnyRole\(\s*\[|hasRole\(\s*[\'"]/', $line) === 1) {
                $offenders[] = str_replace(base_path().'/', '', $file->getPathname()).':'.($number + 1);
            }
        }
    }

    expect($offenders)->toBe([]);
});
