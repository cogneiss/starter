<?php

declare(strict_types=1);

use App\Models\Media;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\OrganizationContext;
use App\Support\PurgeOrganizationMedia;
use Illuminate\Support\Facades\Storage;

it('removes the files and rows of an organization purged by the command', function (): void {
    Storage::fake('public');

    $expired = Organization::factory()->create();
    $kept = Organization::factory()->create();

    $files = [];

    foreach ([$expired, $kept] as $organization) {
        $user = User::factory()->forOrganization($organization)->create();
        $membership = $user->memberships()->firstOrFail();

        $media = OrganizationContext::run($organization, fn (): Media => Media::factory()->create([
            'organization_id' => $organization->id,
            'model_type' => (new OrganizationMembership)->getMorphClass(),
            'model_id' => $membership->id,
            'collection_name' => 'avatar',
            'disk' => 'public',
            'file_name' => 'face.png',
        ]));
        Storage::disk('public')->put("{$media->id}/face.png", 'bytes');
        $files[$organization->id] = "{$media->id}/face.png";
    }

    $expired->forceFill(['deleted_at' => now()->subDays(31)])->save();

    $this->artisan('organizations:purge-archived')->assertSuccessful();

    expect(Storage::disk('public')->exists($files[$expired->id]))->toBeFalse()
        ->and(Storage::disk('public')->exists($files[$kept->id]))->toBeTrue()
        ->and(Media::withoutOrganizationScope()->where('organization_id', $expired->id)->exists())->toBeFalse()
        ->and(Media::withoutOrganizationScope()->where('organization_id', $kept->id)->exists())->toBeTrue();
});

it('is registered as a file purger', function (): void {
    expect(config('organizations.file_purgers'))->toContain(PurgeOrganizationMedia::class);
});
