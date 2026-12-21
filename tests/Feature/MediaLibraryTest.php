<?php

declare(strict_types=1);

use App\Actions\AttachScannedMedia;
use App\Models\Media;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\TempUpload;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('temp-uploads');

    $this->organization = Organization::factory()->create();
    $this->user = User::factory()->forOrganization($this->organization)->create();
    $this->membership = $this->user->memberships()->firstOrFail();
});

function storedUpload(Organization $organization, User $user, string $state = 'clean', string $mime = 'image/png'): TempUpload
{
    $path = 'member-avatars/'.fake()->uuid().'.png';
    Storage::disk('temp-uploads')->put($path, UploadedFile::fake()->image('a.png', 50, 50)->getContent());

    $factory = TempUpload::factory()->state([
        'organization_id' => $organization->id,
        'user_id' => $user->id,
        'path' => $path,
        'original_name' => 'face.png',
        'mime' => $mime,
    ]);

    return ($state === 'none' ? $factory : $factory->{$state}())->create();
}

function attach(object $test, TempUpload $upload, ?OrganizationMembership $to = null): Media
{
    return OrganizationContext::run(
        $test->organization,
        fn (): Media => resolve(AttachScannedMedia::class)->handle($to ?? $test->membership, $upload, 'avatar'),
    );
}

it('attaches a clean upload as organization-owned media and deletes the temp file', function (): void {
    $upload = storedUpload($this->organization, $this->user);

    $media = attach($this, $upload);

    expect($media->organization_id)->toBe($this->organization->id)
        ->and($media->collection_name)->toBe('avatar')
        ->and($media->model_id)->toBe($this->membership->id)
        ->and(Storage::disk('public')->exists($media->getPathRelativeToRoot()))->toBeTrue()
        ->and(Storage::disk('temp-uploads')->exists($upload->path))->toBeFalse()
        ->and($upload->refresh()->promoted_at)->not->toBeNull();
});

it('refuses an unscanned upload and an infected one', function (string $state): void {
    $upload = storedUpload($this->organization, $this->user, $state);

    expect(fn (): Media => attach($this, $upload))->toThrow(ValidationException::class)
        ->and(Media::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(Storage::disk('temp-uploads')->exists($upload->path))->toBeFalse();
})->with(['none', 'infected']);

it('refuses a type it does not store', function (): void {
    $upload = storedUpload($this->organization, $this->user, 'clean', 'image/svg+xml');

    expect(fn (): Media => attach($this, $upload))->toThrow(ValidationException::class);
});

it('treats another organizations upload as absent', function (): void {
    $other = Organization::factory()->create();
    $stranger = User::factory()->forOrganization($other)->create();
    $upload = storedUpload($other, $stranger);

    expect(fn (): Media => attach($this, $upload))->toThrow(ModelNotFoundException::class)
        ->and(Media::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('keeps one avatar per membership', function (): void {
    attach($this, storedUpload($this->organization, $this->user));
    attach($this, storedUpload($this->organization, $this->user));

    expect(Media::withoutOrganizationScope()->count())->toBe(1);
});

it('signs the address when the disk can sign one', function (): void {
    $media = attach($this, storedUpload($this->organization, $this->user));

    expect($media->displayUrl())->toContain('expiration=');
});

it('falls back to the plain address when the disk cannot sign one', function (): void {
    $media = attach($this, storedUpload($this->organization, $this->user));

    $disk = Mockery::mock(Storage::disk('public'))->makePartial();
    $disk->shouldReceive('providesTemporaryUrls')->andReturn(false);
    Storage::partialMock()->shouldReceive('disk')->with('public')->andReturn($disk);

    expect($media->displayUrl())->toBe($media->getUrl());
});

it('does not queue conversions', function (): void {
    expect(config('media-library.queue_conversions_by_default'))->toBeFalse();
});

it('has no addMedia call outside AttachScannedMedia', function (): void {
    $offenders = collect(File::allFiles(app_path()))
        ->reject(fn (SplFileInfo $file): bool => $file->getFilename() === 'AttachScannedMedia.php')
        ->filter(fn (SplFileInfo $file): bool => preg_match('/->addMedia(?:From\w+)?\(/', (string) file_get_contents($file->getPathname())) === 1)
        ->map(fn (SplFileInfo $file): string => $file->getPathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});
