<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\TempUpload;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

it('force-deletes organizations archived past the window and removes their files', function (): void {
    Storage::fake(config()->string('uploads.disk'));

    $expired = Organization::factory()->create();
    $owner = User::factory()->forOrganization($expired)->create();
    $upload = TempUpload::factory()->create(['organization_id' => $expired->id, 'user_id' => $owner->id]);
    Storage::disk($upload->disk)->put($upload->path, 'bytes');
    $expired->forceFill(['deleted_at' => now()->subDays(31)])->save();

    $this->artisan('organizations:purge-archived')
        ->expectsOutputToContain('Purged 1 archived organization(s).')
        ->assertSuccessful();

    expect(Organization::withTrashed()->find($expired->id))->toBeNull()
        ->and(Storage::disk($upload->disk)->exists($upload->path))->toBeFalse()
        ->and(TempUpload::withoutOrganizationScope()->whereKey($upload->id)->exists())->toBeFalse();
});

it('leaves recent archives and active organizations alone', function (): void {
    $recent = Organization::factory()->create();
    $recent->forceFill(['deleted_at' => now()->subDays(5)])->save();
    $active = Organization::factory()->create();

    $this->artisan('organizations:purge-archived')
        ->expectsOutputToContain('Purged 0 archived organization(s).')
        ->assertSuccessful();

    expect(Organization::withTrashed()->find($recent->id))->not->toBeNull()
        ->and(Organization::query()->find($active->id))->not->toBeNull();
});
