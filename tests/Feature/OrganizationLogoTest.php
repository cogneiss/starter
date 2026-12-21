<?php

declare(strict_types=1);

use App\Actions\UpdateOrganizationLogo;
use App\Contracts\FileScanner;
use App\Jobs\ScanTempUpload;
use App\Models\Organization;
use App\Models\TempUpload;
use App\Models\User;
use App\Support\PurgeOrganizationLogo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
 * Shadows function_exists() inside App\Actions so one test can pretend GD is
 * missing. It must exist before any test runs the action: PHP caches the global
 * fallback of an unqualified call the first time it resolves.
 */
eval('namespace App\Actions; function function_exists(string $name): bool { return ($GLOBALS["without_gd"] ?? false) ? false : \function_exists($name); }');

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('temp-uploads');

    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

function uploadLogo(object $test, ?UploadedFile $file = null, ?User $as = null)
{
    return $test->actingAs($as ?? $test->owner)
        ->post(route('organization-logo.store'), [
            'logo' => $file ?? UploadedFile::fake()->image('logo.png', 200, 200),
        ]);
}

it('stores a clean PNG on the public disk and exposes its url', function (): void {
    uploadLogo($this)->assertRedirect(route('organization.edit'));

    $this->organization->refresh();

    expect($this->organization->logo_path)->toStartWith("organization-logos/{$this->organization->id}/")
        ->and($this->organization->logoUrl())->not->toBeNull()
        ->and(Storage::disk('public')->exists($this->organization->logo_path))->toBeTrue()
        ->and(TempUpload::query()->count())->toBe(1)
        ->and(Storage::disk('temp-uploads')->allFiles())->toBe([]);
});

it('refuses SVG, even when it is named like an image', function (): void {
    $svg = UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

    uploadLogo($this, $svg)->assertSessionHasErrors('logo');
    uploadLogo($this, UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'))
        ->assertSessionHasErrors('logo');

    expect($this->organization->refresh()->logo_path)->toBeNull();
});

it('refuses a file over 1 MB and one over 1024 pixels', function (): void {
    uploadLogo($this, UploadedFile::fake()->image('big.png', 200, 200)->size(2048))
        ->assertSessionHasErrors('logo');

    uploadLogo($this, UploadedFile::fake()->image('wide.png', 1025, 100))
        ->assertSessionHasErrors('logo');

    expect($this->organization->refresh()->logo_path)->toBeNull();
});

it('does not promote a logo nobody has scanned', function (): void {
    Bus::fake([ScanTempUpload::class]);

    uploadLogo($this)->assertSessionHasErrors('logo');

    expect($this->organization->refresh()->logo_path)->toBeNull()
        ->and(TempUpload::query()->first()->promoted_at)->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('refuses a logo the scanner calls infected', function (): void {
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

    uploadLogo($this)->assertSessionHasErrors('logo');

    expect($this->organization->refresh()->logo_path)->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([])
        ->and(Storage::disk('temp-uploads')->allFiles())->toBe([]);
});

it('deletes the old file when the logo is replaced', function (): void {
    uploadLogo($this);
    $old = $this->organization->refresh()->logo_path;

    uploadLogo($this, UploadedFile::fake()->image('next.jpg', 100, 100));
    $new = $this->organization->refresh()->logo_path;

    expect($new)->not->toBe($old)
        ->and(Storage::disk('public')->exists($old))->toBeFalse()
        ->and(Storage::disk('public')->exists($new))->toBeTrue();
});

it('removes the logo and its file', function (): void {
    uploadLogo($this);
    $path = $this->organization->refresh()->logo_path;

    $this->actingAs($this->owner)
        ->delete(route('organization-logo.destroy'))
        ->assertRedirect(route('organization.edit'));

    expect($this->organization->refresh()->logo_path)->toBeNull()
        ->and(Storage::disk('public')->exists($path))->toBeFalse();
});

it('needs the organization.update permission', function (): void {
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    uploadLogo($this, null, $member)->assertForbidden();

    $this->actingAs($member)->delete(route('organization-logo.destroy'))->assertForbidden();

    expect($this->organization->refresh()->logo_path)->toBeNull();
});

it('only ever touches the organization the request is bound to', function (): void {
    $other = Organization::factory()->create();
    $other->forceFill(['logo_path' => 'organization-logos/other/keep.png'])->save();
    Storage::disk('public')->put('organization-logos/other/keep.png', 'x');

    uploadLogo($this);
    $this->actingAs($this->owner)->delete(route('organization-logo.destroy'));

    expect($other->refresh()->logo_path)->toBe('organization-logos/other/keep.png')
        ->and(Storage::disk('public')->exists('organization-logos/other/keep.png'))->toBeTrue();
});

it('sends a user who belongs to no organization away without touching any logo', function (): void {
    $this->organization->forceFill(['logo_path' => 'organization-logos/keep.png'])->save();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->delete(route('organization-logo.destroy'))->assertRedirect();

    expect($this->organization->refresh()->logo_path)->toBe('organization-logos/keep.png');
});

it('purges the logo directory with the organization', function (): void {
    uploadLogo($this);
    $path = $this->organization->refresh()->logo_path;

    (new PurgeOrganizationLogo)->purge($this->organization);

    expect(Storage::disk('public')->exists($path))->toBeFalse()
        ->and(resolve(UpdateOrganizationLogo::class))->toBeInstanceOf(UpdateOrganizationLogo::class);
});

function logoUpload(object $test, string $bytes, string $mime): TempUpload
{
    $path = 'temp/'.fake()->uuid();

    Storage::disk('temp-uploads')->put($path, $bytes);

    return TempUpload::factory()->clean()->create([
        'organization_id' => $test->organization->id,
        'user_id' => $test->owner->id,
        'disk' => 'temp-uploads',
        'path' => $path,
        'mime' => $mime,
    ]);
}

function pngBytes(): string
{
    $image = imagecreatetruecolor(8, 8);

    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

it('re-encodes a WebP logo and stores it with a webp extension', function (): void {
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagewebp($image);
    $webp = (string) ob_get_clean();

    $organization = resolve(UpdateOrganizationLogo::class)->handle($this->organization, logoUpload($this, $webp, 'image/webp'));

    $stored = Storage::disk('public')->get($organization->logo_path);

    expect($organization->logo_path)->toEndWith('.webp')
        ->and(mb_substr($stored, 0, 4))->toBe('RIFF')
        ->and(mb_substr($stored, 8, 4))->toBe('WEBP');
});

it('refuses bytes GD cannot decode and leaves nothing behind', function (): void {
    $upload = logoUpload($this, 'this is not an image', 'image/png');

    expect(fn () => resolve(UpdateOrganizationLogo::class)->handle($this->organization, $upload))
        ->toThrow(ValidationException::class);

    expect($this->organization->refresh()->logo_path)->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([])
        ->and(Storage::disk('temp-uploads')->allFiles())->toBe([]);
});

it('stores the bytes as they arrived when the GD extension is missing', function (): void {
    $bytes = pngBytes().'metadata-that-gd-would-drop';
    $GLOBALS['without_gd'] = true;

    try {
        $organization = resolve(UpdateOrganizationLogo::class)->handle($this->organization, logoUpload($this, $bytes, 'image/png'));
    } finally {
        $GLOBALS['without_gd'] = false;
    }

    expect(Storage::disk('public')->get($organization->logo_path))->toBe($bytes);
});
