<?php

declare(strict_types=1);

use App\Models\Announcement;
use App\Models\Organization;
use App\Models\User;

/**
 * An active announcement renders as an accessible status banner, and
 * dismissing it removes it for good.
 */
it('Announcement banner is accessible and stays dismissed', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization)->create();

    Announcement::factory()->create(['title' => 'Scheduled maintenance', 'level' => 'warning']);

    $this->actingAs($user);

    visit('/dashboard')
        ->assertSee('Scheduled maintenance')
        ->assertPresent('[data-test="announcement-banner"][role="status"]')
        ->assertNoAccessibilityIssues(level: 3)
        ->click('[data-test="announcement-dismiss"]')
        ->assertMissing('[data-test="announcement-banner"]')
        ->assertNoConsoleLogs()
        ->assertNoJavaScriptErrors();

    expect($user->fresh()->id)->not->toBeNull();

    visit('/dashboard')->assertDontSee('Scheduled maintenance');
});

/**
 * Markdown in the message is formatted, and raw HTML in it never runs.
 */
it('Announcement banner formats markdown and strips raw html', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization)->create();

    Announcement::factory()->create([
        'title' => 'Heads up',
        'body' => '**Tonight** <script>window.bannerXss = 1</script><img src=x onerror="window.bannerXss = 1"> [status](https://status.test)',
    ]);

    $this->actingAs($user);

    visit('/dashboard')
        ->assertPresent('[data-test="announcement-banner"] span strong')
        ->assertPresent('[data-test="announcement-banner"] a[href="https://status.test"][target="_blank"][rel="noopener noreferrer"]')
        ->assertScript('typeof window.bannerXss', 'undefined')
        ->assertNoAccessibilityIssues(level: 3)
        ->assertNoConsoleLogs()
        ->assertNoJavaScriptErrors();
});
