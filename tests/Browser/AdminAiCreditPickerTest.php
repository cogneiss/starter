<?php

declare(strict_types=1);

use App\Models\AiCreditLedgerEntry;
use App\Models\Organization;
use App\Models\User;

it('narrows the organization picker on the server and keeps a chosen organization visible', function (): void {
    $other = Organization::factory()->create(['name' => 'Alpine Bakery']);
    $wanted = Organization::factory()->create(['name' => 'Zebra Logistics']);

    $this->actingAs(User::factory()->superAdmin()->forOrganization($other)->create());

    $page = visit('/admin/ai-credits/create')
        ->click('[data-test="organization_id-input"]')
        ->assertPresent('[data-test="organization_id-option-'.$other->id.'"]')
        ->assertPresent('[data-test="organization_id-option-'.$wanted->id.'"]');

    $page->type('[data-test="organization_id-input"]', 'zebra')
        ->wait(1)
        ->assertQueryStringHas('search', 'zebra')
        ->assertMissing('[data-test="organization_id-option-'.$other->id.'"]')
        ->click('[data-test="organization_id-option-'.$wanted->id.'"]')
        ->assertValue('[data-test="organization_id-input"]', 'Zebra Logistics');

    $page->click('[data-test="organization_id-input"]')
        ->type('[data-test="organization_id-input"]', 'zebra')
        ->wait(1)
        ->assertQueryStringHas('search', 'zebra')
        ->click('#micros')
        ->assertValue('[data-test="organization_id-input"]', 'Zebra Logistics')
        ->assertNoAccessibilityIssues(level: 3)
        ->assertNoJavaScriptErrors();
});

it('shows the empty text when no organization matches', function (): void {
    $this->actingAs(User::factory()->superAdmin()->create());

    visit('/admin/ai-credits/create')
        ->click('[data-test="organization_id-input"]')
        ->type('[data-test="organization_id-input"]', 'nothing-has-this-name')
        ->wait(1)
        ->assertPresent('[data-test="organization_id-empty"]')
        ->assertSee('No organization matches that search.')
        ->assertNoJavaScriptErrors();
});

it('submits the id of the picked organization', function (): void {
    $wanted = Organization::factory()->create(['name' => 'Zebra Logistics']);

    $this->actingAs(User::factory()->superAdmin()->create());

    visit('/admin/ai-credits/create')
        ->click('[data-test="organization_id-input"]')
        ->click('[data-test="organization_id-option-'.$wanted->id.'"]')
        ->fill('micros', '1000')
        ->fill('reason', 'Goodwill')
        ->press('Grant credit')
        ->assertPathContains('/admin');

    expect(AiCreditLedgerEntry::withoutOrganizationScope()->sole()->organization_id)->toBe($wanted->id);
});
