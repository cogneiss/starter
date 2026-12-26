<?php

declare(strict_types=1);

use App\Models\Announcement;
use App\Models\Organization;
use App\Models\User;

it('picks an audience, saves it and shows the name again on reopening', function (): void {
    $target = Organization::factory()->create(['name' => 'Zebra Logistics']);

    $this->actingAs(User::factory()->superAdmin()->create());

    visit('/admin/announcements/create')
        ->fill('title', 'Maintenance')
        ->fill('body', 'Back soon.')
        ->fill('starts_at', now()->addDay()->format('Y-m-d\TH:i'))
        ->click('[data-test="organization_id-input"]')
        ->click('[data-test="organization_id-option-'.$target->id.'"]')
        ->press('Save')
        ->assertPathContains('/admin');

    $announcement = Announcement::query()->sole();

    expect($announcement->organization_id)->toBe($target->id);

    visit('/admin/announcements/'.$announcement->id.'/edit')
        ->assertValue('[data-test="organization_id-input"]', 'Zebra Logistics')
        ->assertNoAccessibilityIssues(level: 3)
        ->assertNoConsoleLogs();
});

it('clears the audience so the announcement goes to every organization', function (): void {
    $target = Organization::factory()->create(['name' => 'Zebra Logistics']);
    $announcement = Announcement::factory()->create(['organization_id' => $target->id]);

    $this->actingAs(User::factory()->superAdmin()->create());

    visit('/admin/announcements/'.$announcement->id.'/edit')
        ->click('[data-test="organization_id-clear"]')
        ->press('Save')
        ->assertPathContains('/admin');

    expect($announcement->refresh()->organization_id)->toBeNull();
});
