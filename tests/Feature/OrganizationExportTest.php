<?php

declare(strict_types=1);

use App\Concerns\BelongsToOrganization;
use App\Enums\OrganizationExportStatus;
use App\Jobs\BuildOrganizationExport;
use App\Models\Activity;
use App\Models\ApiIdempotencyKey;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\OrganizationExport;
use App\Models\Role;
use App\Models\TempUpload;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Notifications\OrganizationExportReady;
use App\Support\OrganizationExportManifest;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('temp-uploads');

    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
    $this->other = Organization::factory()->create();
});

/**
 * Runs the export for the organization and returns the finished row.
 */
function buildExport(Organization $organization, ?User $requester = null): OrganizationExport
{
    $export = OrganizationExport::factory()->create([
        'organization_id' => $organization->id,
        'requested_by_id' => $requester?->id,
    ]);

    dispatch_sync(new BuildOrganizationExport($organization->id, $export->id));

    return OrganizationExport::withoutOrganizationScope()->findOrFail($export->id);
}

function exportZip(OrganizationExport $export): ZipArchive
{
    $zip = new ZipArchive();
    $zip->open(Storage::disk($export->disk)->path((string) $export->path));

    return $zip;
}

it('lets the owner request an export and queues the build', function (): void {
    Queue::fake();

    $this->actingAs($this->owner)
        ->post(route('organization-export.store'))
        ->assertRedirect(route('organization-export.index'));

    $export = OrganizationExport::withoutOrganizationScope()->sole();

    expect($export->status)->toBe(OrganizationExportStatus::Pending)
        ->and($export->organization_id)->toBe($this->organization->id)
        ->and($export->requested_by_id)->toBe($this->owner->id);

    Queue::assertPushed(BuildOrganizationExport::class);

    $this->assertDatabaseHas('activity_log', ['event' => 'export.requested', 'organization_id' => $this->organization->id]);
});

it('refuses everyone but the owner', function (): void {
    $admin = User::factory()->forOrganization($this->organization, 'Admin')->create();

    $this->actingAs($admin)->post(route('organization-export.store'))->assertForbidden();
    $this->actingAs($admin)->get(route('organization-export.index'))->assertForbidden();

    expect(OrganizationExport::withoutOrganizationScope()->count())->toBe(0);
});

it('answers 409 while an export is pending or building', function (): void {
    Queue::fake();

    OrganizationExport::factory()->building()->create(['organization_id' => $this->organization->id]);

    $this->actingAs($this->owner)->post(route('organization-export.store'))->assertStatus(409);

    expect(OrganizationExport::withoutOrganizationScope()->count())->toBe(1);
});

it('lists only its own exports', function (): void {
    OrganizationExport::factory()->ready()->create(['organization_id' => $this->organization->id]);
    OrganizationExport::factory()->ready()->create(['organization_id' => $this->other->id]);

    $page = $this->actingAs($this->owner)->get(route('organization-export.index'))->assertOk()->inertiaPage();

    expect($page['props']['exports'])->toHaveCount(1)
        ->and(json_encode($page['props']['exports']))->not->toContain('"path"');
});

it('holds no row of another organization and no secret', function (): void {
    $secret = 'whsec_canary_'.str_repeat('a', 20);
    $tokenHash = hash('sha256', 'token-canary');

    WebhookEndpoint::factory()->create(['organization_id' => $this->organization->id, 'secret' => $secret, 'description' => 'mine']);
    WebhookEndpoint::factory()->create(['organization_id' => $this->other->id, 'description' => 'theirs-marker']);
    ApiToken::factory()->create([
        'organization_id' => $this->organization->id,
        'tokenable_id' => $this->owner->id,
        'token' => $tokenHash,
    ]);

    $export = buildExport($this->organization, $this->owner);

    expect($export->status)->toBe(OrganizationExportStatus::Ready);

    $zip = exportZip($export);
    $all = '';

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $all .= (string) $zip->getFromIndex($i);
    }

    expect($all)->toContain('mine')
        ->and($all)->not->toContain('theirs-marker')
        ->and($all)->not->toContain($this->other->id)
        ->and($all)->not->toContain($secret)
        ->and($all)->not->toContain($tokenHash);

    expect((string) $zip->getFromName('webhook_endpoints.jsonl'))->not->toContain('"secret"');
});

it('writes a file for every organization-owned model', function (): void {
    $export = buildExport($this->organization);

    $expected = [];

    foreach (File::allFiles(app_path('Models')) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $class = 'App\\Models\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

        if (in_array(BelongsToOrganization::class, class_uses_recursive($class), true) && ! in_array($class, [OrganizationExport::class, ApiIdempotencyKey::class], true)) {
            $expected[] = (new $class)->getTable().'.jsonl';
        }
    }

    $zip = exportZip($export);
    $actual = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);

        if (str_ends_with($name, '.jsonl') && ! in_array($name, ['memberships.jsonl', 'roles.jsonl'], true)) {
            $actual[] = $name;
        }
    }

    sort($expected);
    sort($actual);

    expect($actual)->toBe($expected)
        ->and(count(resolve(OrganizationExportManifest::class)->models()))->toBe(count($expected));
});

it('never exports a credential-shaped column', function (): void {
    $manifest = resolve(OrganizationExportManifest::class);

    foreach ($manifest->models() as $class) {
        $model = new $class;

        foreach (Schema::getColumnListing($model->getTable()) as $column) {
            if ($manifest->exportsColumn($model, $column)) {
                expect($column)->not->toMatch('/(^|_)(secret|password|signature|hash)$|^token$/');
            }
        }
    }
});

it('records a checksum that matches the file and a manifest that matches the rows', function (): void {
    WebhookEndpoint::factory()->count(2)->create(['organization_id' => $this->organization->id]);

    $upload = TempUpload::factory()->clean()->create([
        'organization_id' => $this->organization->id,
        'user_id' => $this->owner->id,
        'promoted_at' => now(),
        'path' => 'imports/kept.csv',
        'original_name' => 'kept.csv',
    ]);
    Storage::disk('temp-uploads')->put('imports/kept.csv', 'a,b');

    $export = buildExport($this->organization, $this->owner);

    expect($export->checksum_sha256)->toBe(hash_file('sha256', Storage::disk('local')->path((string) $export->path)))
        ->and($export->size_bytes)->toBe(Storage::disk('local')->size((string) $export->path))
        ->and($export->expires_at?->isFuture())->toBeTrue();

    $zip = exportZip($export);
    $manifest = json_decode((string) $zip->getFromName('manifest.json'), true, flags: JSON_THROW_ON_ERROR);
    $entry = collect($manifest['files'])->firstWhere('table', 'webhook_endpoints');

    expect($entry['rows'])->toBe(2)
        ->and($entry['sha256'])->toBe(hash('sha256', (string) $zip->getFromName('webhook_endpoints.jsonl')))
        ->and($manifest['organization']['id'])->toBe($this->organization->id)
        ->and($zip->getFromName("uploads/{$upload->id}-kept.csv"))->toBe('a,b');

    $this->assertDatabaseHas('activity_log', ['event' => 'export.ready']);
    expect($this->owner->notifications()->count())->toBe(1)
        ->and($this->owner->notifications()->first()->type)->toBe(OrganizationExportReady::class);
});

it('serves a signed download to the owner and writes an audit entry', function (): void {
    $export = buildExport($this->organization, $this->owner);

    $url = URL::temporarySignedRoute('organization-export.download', now()->addMinutes(30), ['export' => $export->id]);

    $this->actingAs($this->owner)->get($url)->assertOk()->assertDownload('organization-export.zip');

    expect(Activity::withoutOrganizationScope()->where('event', 'export.downloaded')->count())->toBe(1);
});

it('refuses an unsigned or tampered download link', function (): void {
    $export = buildExport($this->organization, $this->owner);

    $this->actingAs($this->owner)->get(route('organization-export.download', $export))->assertForbidden();
});

it('answers 404 for another organizations export id', function (): void {
    $foreign = OrganizationExport::factory()->ready()->create(['organization_id' => $this->other->id]);

    $url = URL::temporarySignedRoute('organization-export.download', now()->addMinutes(30), ['export' => $foreign->id]);

    $this->actingAs($this->owner)->get($url)->assertNotFound();
});

it('refuses a signed link held by someone without the permission', function (): void {
    $export = buildExport($this->organization, $this->owner);
    $admin = User::factory()->forOrganization($this->organization, 'Admin')->create();

    $url = URL::temporarySignedRoute('organization-export.download', now()->addMinutes(30), ['export' => $export->id]);

    $this->actingAs($admin)->get($url)->assertForbidden();
});

it('answers 410 for a lapsed export and deletes its file', function (): void {
    $export = buildExport($this->organization, $this->owner);
    $path = (string) $export->path;

    $export->forceFill(['expires_at' => now()->subMinute()])->save();

    $url = URL::temporarySignedRoute('organization-export.download', now()->addMinutes(30), ['export' => $export->id]);

    $this->actingAs($this->owner)->get($url)->assertStatus(410);

    Storage::disk('local')->assertMissing($path);

    expect($export->fresh()->status)->toBe(OrganizationExportStatus::Expired);
});

it('marks a failed build with a fixed message key and no exception text', function (): void {
    $export = OrganizationExport::factory()->create(['organization_id' => $this->organization->id, 'disk' => 'no-such-disk']);

    dispatch_sync(new BuildOrganizationExport($this->organization->id, $export->id));

    $export = $export->fresh();

    expect($export->status)->toBe(OrganizationExportStatus::Failed)
        ->and($export->failure_reason)->toBe('organization_export.failed')
        ->and($export->path)->toBeNull();

    $this->actingAs($this->owner)->get(route('organization-export.index'))->assertOk();
});

it('fails the export when the archive cannot be written to its disk', function (): void {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('writeStream')->andReturn(false);
    Storage::set('local', $disk);

    $export = buildExport($this->organization, $this->owner);

    expect($export->status)->toBe(OrganizationExportStatus::Failed)
        ->and($export->path)->toBeNull();
});

it('keeps a finished export ready when announcing it fails', function (): void {
    Event::listen('eloquent.creating: '.Activity::class, function (): void {
        throw new RuntimeException('audit down');
    });

    $export = buildExport($this->organization, $this->owner);

    expect($export->status)->toBe(OrganizationExportStatus::Ready)
        ->and($export->path)->not->toBeNull();
});

it('skips a promoted upload whose bytes are already gone', function (): void {
    TempUpload::factory()->clean()->create([
        'organization_id' => $this->organization->id,
        'user_id' => $this->owner->id,
        'promoted_at' => now(),
        'path' => 'imports/gone.csv',
    ]);

    $export = buildExport($this->organization);

    expect($export->status)->toBe(OrganizationExportStatus::Ready);
});

it('includes the logo when the organization has one', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('organization-logos/logo.png', 'png-bytes');
    Organization::query()->whereKey($this->organization->id)->update(['logo_path' => 'organization-logos/logo.png']);

    $export = buildExport($this->organization);

    expect(exportZip($export)->getFromName('logo/logo.png'))->toBe('png-bytes');
});

it('deletes the export files when an archived organization is purged', function (): void {
    $export = buildExport($this->organization);
    $keep = buildExport($this->other);

    expect(Storage::disk($export->disk)->exists($export->path))->toBeTrue();

    $this->organization->forceFill(['deleted_at' => now()->subDays(31)])->save();

    $this->artisan('organizations:purge-archived')->assertSuccessful();

    expect(Storage::disk($export->disk)->exists($export->path))->toBeFalse()
        ->and(Storage::disk($keep->disk)->exists($keep->path))->toBeTrue();
});

it("exports this organization's memberships and roles, and nothing from another", function (): void {
    $admin = User::factory()->forOrganization($this->organization, 'Admin')->create(['name' => 'Ada Admin', 'email' => 'ada@example.test']);
    $foreign = User::factory()->forOrganization($this->other, 'Admin')->create(['name' => 'Fay Foreign', 'email' => 'fay@example.test']);

    $export = buildExport($this->organization, $this->owner);
    $zip = exportZip($export);

    $memberships = collect(explode("\n", mb_trim((string) $zip->getFromName('memberships.jsonl'))))
        ->map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR));
    $roles = collect(explode("\n", mb_trim((string) $zip->getFromName('roles.jsonl'))))
        ->map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR));

    expect($memberships->pluck('user_id')->sort()->values()->all())->toBe(collect([$this->owner->id, $admin->id])->sort()->values()->all())
        ->and($memberships->firstWhere('user_id', $admin->id))->toMatchArray([
            'organization_id' => $this->organization->id,
            'user_name' => 'Ada Admin',
            'user_email' => 'ada@example.test',
            'roles' => ['Admin'],
        ])
        ->and($memberships->firstWhere('user_id', $this->owner->id)['roles'])->not->toBeEmpty()
        ->and($roles->pluck('organization_id')->unique()->all())->toBe([$this->organization->id])
        ->and($roles->firstWhere('name', 'Owner')['permissions'])->toContain('organization.export');

    $all = '';

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $all .= (string) $zip->getFromIndex($i);
    }

    expect($all)->not->toContain($foreign->id)
        ->and($all)->not->toContain('fay@example.test')
        ->and($all)->not->toContain($this->other->id);

    $manifest = json_decode((string) $zip->getFromName('manifest.json'), true, flags: JSON_THROW_ON_ERROR);
    $entry = collect($manifest['files'])->firstWhere('file', 'memberships.jsonl');

    expect($entry['rows'])->toBe(2)
        ->and($entry['sha256'])->toBe(hash('sha256', (string) $zip->getFromName('memberships.jsonl')));
});

it('writes no credential column into the memberships file', function (): void {
    $this->owner->forceFill(['remember_token' => 'remember-canary'])->save();
    $passwordHash = (string) $this->owner->password;

    $zip = exportZip(buildExport($this->organization, $this->owner));
    $line = json_decode(explode("\n", mb_trim((string) $zip->getFromName('memberships.jsonl')))[0], true, flags: JSON_THROW_ON_ERROR);

    expect(array_keys($line))->toEqualCanonicalizing(['id', 'organization_id', 'user_id', 'status', 'two_factor_grace_ends_at', 'joined_at', 'created_at', 'updated_at', 'user_name', 'user_email', 'roles'])
        ->and((string) $zip->getFromName('memberships.jsonl'))->not->toContain('remember-canary')
        ->and((string) $zip->getFromName('memberships.jsonl'))->not->toContain($passwordHash);
});

it('exports a custom role with its permissions', function (): void {
    $role = Role::query()->create([
        'organization_id' => $this->organization->id,
        'name' => 'Billing manager',
        'guard_name' => config()->string('auth.defaults.guard'),
        'protected' => false,
    ]);
    $role->syncPermissions(['members.view', 'audit.view']);

    $zip = exportZip(buildExport($this->organization, $this->owner));
    $roles = collect(explode("\n", mb_trim((string) $zip->getFromName('roles.jsonl'))))
        ->map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR));

    expect($roles->firstWhere('name', 'Billing manager')['permissions'])->toEqualCanonicalizing(['members.view', 'audit.view']);
});
