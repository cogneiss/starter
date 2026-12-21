<?php

declare(strict_types=1);

use App\Actions\DeleteAccount;
use App\Actions\DeleteUser;
use App\Contracts\FileScanner;
use App\Jobs\ScanTempUpload;
use App\Models\Media;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('temp-uploads');

    $this->organization = Organization::factory()->create();
    $this->member = User::factory()->forOrganization($this->organization, 'Member')->create();
});

function uploadAvatar(object $test, ?UploadedFile $file = null)
{
    return $test->actingAs($test->member)->post(route('member-avatar.store'), [
        'avatar' => $file ?? UploadedFile::fake()->image('me.png', 200, 200),
    ]);
}

it('uploads an avatar for the own membership and shows it on the profile page', function (): void {
    uploadAvatar($this)->assertRedirect(route('user-profile.edit'));

    $membership = $this->member->memberships()->firstOrFail();

    expect($membership->getFirstMedia('avatar'))->not->toBeNull()
        ->and($membership->avatarUrl())->not->toBeNull()
        ->and(Storage::disk('temp-uploads')->allFiles())->toBe([]);

    $this->actingAs($this->member)
        ->get(route('user-profile.edit'))
        ->assertInertia(fn ($page) => $page
            ->component('user-profile/edit')
            ->where('memberAvatarUrl', $membership->avatarUrl()));
});

it('replaces the avatar', function (): void {
    uploadAvatar($this);
    $first = Media::query()->firstOrFail();

    uploadAvatar($this, UploadedFile::fake()->image('next.jpg', 100, 100));

    $current = Media::query()->get();

    expect($current)->toHaveCount(1)
        ->and($current->first()->id)->not->toBe($first->id)
        ->and(Storage::disk('public')->exists($first->getPathRelativeToRoot()))->toBeFalse();
});

it('removes the avatar and its file', function (): void {
    uploadAvatar($this);
    $path = Media::query()->firstOrFail()->getPathRelativeToRoot();

    $this->actingAs($this->member)
        ->delete(route('member-avatar.destroy'))
        ->assertRedirect(route('user-profile.edit'));

    expect(Media::query()->count())->toBe(0)
        ->and(Storage::disk('public')->exists($path))->toBeFalse();
});

it('removes the avatar file when the membership is deleted, with no organization bound', function (): void {
    uploadAvatar($this);
    $media = Media::query()->firstOrFail();
    $path = $media->getPathRelativeToRoot();
    $membership = $this->member->memberships()->firstOrFail();

    resolve(OrganizationContext::class)->forget();
    $membership->delete();

    expect(Media::withoutOrganizationScope()->whereKey($media->id)->exists())->toBeFalse()
        ->and(Storage::disk('public')->exists($path))->toBeFalse();
});

it('removes the avatar row and file when the account is deleted for good or anonymised', function (string $how): void {
    uploadAvatar($this);
    $media = Media::query()->firstOrFail();
    $path = $media->getPathRelativeToRoot();

    resolve(OrganizationContext::class)->forget();

    match ($how) {
        'deleted' => resolve(DeleteUser::class)->handle($this->member),
        'anonymised' => resolve(DeleteAccount::class)->handle($this->member),
    };

    expect(Media::withoutOrganizationScope()->whereKey($media->id)->exists())->toBeFalse()
        ->and(Storage::disk('public')->exists($path))->toBeFalse();
})->with(['deleted', 'anonymised']);

it('refuses an unscanned file', function (): void {
    Bus::fake([ScanTempUpload::class]);

    uploadAvatar($this)->assertSessionHasErrors('avatar');

    expect(Media::query()->count())->toBe(0);
});

it('refuses an infected file', function (): void {
    app()->bind(FileScanner::class, fn (): FileScanner => new class implements FileScanner
    {
        public function scan(string $disk, string $path): string
        {
            return self::INFECTED;
        }

        public function describe(): string
        {
            return 'fake';
        }
    });

    uploadAvatar($this)->assertSessionHasErrors('avatar');

    expect(Media::query()->count())->toBe(0);
});

it('refuses SVG and oversized pictures', function (): void {
    uploadAvatar($this, UploadedFile::fake()->createWithContent('me.png', '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>'))
        ->assertSessionHasErrors('avatar');
    uploadAvatar($this, UploadedFile::fake()->image('wide.png', 1025, 100))->assertSessionHasErrors('avatar');

    expect(Media::query()->count())->toBe(0);
});

it('lists the avatar on the members page and leaves other organizations alone', function (): void {
    $owner = User::factory()->forOrganization($this->organization)->create();
    $other = Organization::factory()->create();
    $stranger = User::factory()->forOrganization($other)->create();

    foreach ([[$this->organization, $this->member], [$other, $stranger]] as [$organization, $user]) {
        OrganizationContext::run($organization, fn (): Media => Media::factory()->create([
            'organization_id' => $organization->id,
            'model_type' => (new OrganizationMembership)->getMorphClass(),
            'model_id' => $user->memberships()->firstOrFail()->id,
            'collection_name' => 'avatar',
            'disk' => 'public',
        ]));
    }

    $this->actingAs($owner)
        ->get(route('organization-member.edit'))
        ->assertInertia(fn ($page) => $page
            ->where('members.rows', function ($rows) use ($owner): bool {
                $rows = collect($rows);

                return is_string($rows->firstWhere('email', $this->member->email)['avatar_url'])
                    && $rows->firstWhere('email', $owner->email)['avatar_url'] === null
                    && $rows->count() === 2;
            }));
});

it('needs a signed-in person', function (): void {
    $this->post(route('member-avatar.store'))->assertRedirect(route('login'));
});
