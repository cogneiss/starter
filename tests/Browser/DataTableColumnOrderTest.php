<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;

/**
 * Column order is a preference of one person, like hidden columns and widths:
 * it lives in their browser, never in the URL, and an entry saved before the
 * order existed must keep loading.
 */
function signInForColumnOrder(): string
{
    $organization = Organization::factory()->create();

    $owner = User::factory()->forOrganization($organization)->create(['name' => 'Aaron Owner']);

    test()->actingAs($owner);

    return sprintf('table:v1:/settings/members:%s', $owner->id);
}

function headerOrderIs(string $first, string $second): string
{
    return sprintf(
        '(() => { const cells = [...document.querySelectorAll("thead th")].map((cell) => cell.textContent.trim()); return cells.indexOf(%s) < cells.indexOf(%s); })()',
        json_encode($first),
        json_encode($second),
    );
}

it('reorders columns with the keyboard and remembers the order', function (): void {
    $key = signInForColumnOrder();

    $page = visit('/settings/members')->wait(1);

    $page->assertScript(headerOrderIs('Name', 'Email'))
        ->click('[data-test="column-controls"]')
        ->assertNoAccessibilityIssues(level: 3)
        ->keys('[data-test="column-grip-name"]', ['Space'])
        ->wait(0.3)
        ->keys('[data-test="column-grip-name"]', ['ArrowDown'])
        ->wait(0.5)
        ->keys('[data-test="column-grip-name"]', ['Space'])
        ->wait(0.5)
        ->assertScript(headerOrderIs('Email', 'Name'))
        ->assertScript('(() => { const rows = document.querySelectorAll("[data-test=table-body] tr"); return rows.length > 0; })()')
        ->assertQueryStringMissing('columns')
        ->assertScript(
            sprintf('JSON.parse(window.localStorage.getItem(%s)).order.length > 0', json_encode($key)),
        );

    $page->navigate('/settings/members')->wait(1);

    $page->assertScript(headerOrderIs('Email', 'Name'))
        ->click('[data-test="column-controls"]')
        ->click('[data-test="columns-reset"]')
        ->assertScript(headerOrderIs('Name', 'Email'))
        ->assertNoConsoleLogs();
});

it('leaves the order alone when a move is cancelled', function (): void {
    signInForColumnOrder();

    $page = visit('/settings/members')->wait(1);

    $page->click('[data-test="column-controls"]')
        ->keys('[data-test="column-grip-name"]', ['Space'])
        ->wait(0.3)
        ->keys('[data-test="column-grip-name"]', ['ArrowDown'])
        ->wait(0.5)
        ->keys('[data-test="column-grip-name"]', ['Escape'])
        ->wait(0.3)
        ->assertScript(headerOrderIs('Name', 'Email'))
        ->assertPresent('[data-test="columns-reset"]')
        ->assertNoConsoleLogs();
});

it('still loads an entry stored before the order existed', function (): void {
    $key = signInForColumnOrder();

    $page = visit('/settings/members')->wait(1);

    $page->assertScript(
        sprintf('(() => { window.localStorage.setItem(%s, JSON.stringify({hidden: ["email"], widths: {}})); return true; })()', json_encode($key)),
    );

    $page->navigate('/settings/members')->wait(1);

    $page->assertScript(headerOrderIs('Name', 'Status'))
        ->assertScript('![...document.querySelectorAll("thead th")].some((cell) => cell.textContent.trim() === "Email")')
        ->assertNoConsoleLogs();
});
