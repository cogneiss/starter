<?php

declare(strict_types=1);

use App\Actions\FindOrganizationOptions;
use App\Models\Organization;

beforeEach(function (): void {
    $this->action = resolve(FindOrganizationOptions::class);
});

it('matches a name fragment regardless of case and returns only id and name', function (): void {
    $wanted = Organization::factory()->create(['name' => 'Zebra Logistics']);
    Organization::factory()->create(['name' => 'Alpine Bakery']);

    expect($this->action->handle('ZEBRA')->all())->toBe([['id' => $wanted->id, 'name' => 'Zebra Logistics']]);
});

it('lists everything ordered by name when the search is empty, capped at twenty', function (): void {
    Organization::factory()->count(25)->sequence(fn ($sequence): array => ['name' => sprintf('Org %02d', $sequence->index)])->create();

    $options = $this->action->handle('');

    expect($options)->toHaveCount(20)
        ->and($options->first()['name'])->toBe('Org 00')
        ->and($options->last()['name'])->toBe('Org 19');
});

it('keeps the selected organization when the search does not match it', function (): void {
    $selected = Organization::factory()->create(['name' => 'Alpine Bakery']);
    Organization::factory()->create(['name' => 'Zebra Logistics']);

    $options = $this->action->handle('zebra', $selected->id);

    expect($options->pluck('name')->all())->toBe(['Alpine Bakery', 'Zebra Logistics']);
});

it('does not double the selected organization when it matches', function (): void {
    $selected = Organization::factory()->create(['name' => 'Zebra Logistics']);

    expect($this->action->handle('zebra', $selected->id))->toHaveCount(1);
});

it('ignores a selected id that does not exist or is empty', function (): void {
    Organization::factory()->create(['name' => 'Zebra Logistics']);

    expect($this->action->handle('zebra', (string) fake()->uuid()))->toHaveCount(1)
        ->and($this->action->handle('zebra', ''))->toHaveCount(1);
});
