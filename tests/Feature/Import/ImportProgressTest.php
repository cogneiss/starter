<?php

declare(strict_types=1);

use App\Jobs\ParseImportBatch;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('temp-uploads');

    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

it('ImportProgress counts the rows per status', function (): void {
    $batch = uploadedImport($this->owner, $this->organization, "email,role\na@example.com,Member\nbad,Member\n");
    runImport($batch, $this->owner);

    $batch->rows()->create(['line_number' => 9, 'data' => [], 'status' => ImportRow::PENDING]);

    $this->actingAs($this->owner)
        ->get(route('import.show', $batch->id))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('batch.total', 3)
            ->where('batch.imported', 1)
            ->where('batch.failed', 1)
            ->where('batch.pending', 1)
            ->has('failures', 1));
});

it('ImportProgress caps the failures at 200 in line order and keeps the full count', function (): void {
    $batch = ImportBatch::factory()->create([
        'organization_id' => $this->organization->id,
        'user_id' => $this->owner->id,
    ]);

    foreach (range(1, 201) as $line) {
        $batch->rows()->create([
            'line_number' => 202 - $line,
            'data' => [],
            'status' => ImportRow::FAILED,
            'errors' => ['nope'],
        ]);
    }

    $this->actingAs($this->owner)
        ->get(route('import.show', $batch->id))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('batch.failed', 201)
            ->has('failures', 200)
            ->where('failures.0.line_number', 1)
            ->where('failures.199.line_number', 200));
});

it('ImportProgress does not show another member a batch', function (): void {
    $batch = uploadedImport($this->owner, $this->organization, "email,role\n");
    $colleague = User::factory()->forOrganization($this->organization)->create();

    $this->actingAs($colleague)->get(route('import.show', $batch->id))->assertNotFound();
});

it('ImportProgress sets the batch back to pending when a retry is queued', function (): void {
    Queue::fake();

    $batch = ImportBatch::factory()->create([
        'organization_id' => $this->organization->id,
        'user_id' => $this->owner->id,
        'status' => 'complete',
    ]);

    $this->actingAs($this->owner)->post(route('import.retry', $batch->id))->assertRedirect();

    expect($batch->refresh()->status)->toBe('pending');
    Queue::assertPushed(ParseImportBatch::class);
});

it('ImportProgress completes the batch when a retry finishes', function (): void {
    $batch = uploadedImport($this->owner, $this->organization, "email,role\nbad,Member\n");
    runImport($batch, $this->owner);
    $batch->forceFill(['status' => 'pending'])->save();

    runImport($batch, $this->owner, onlyFailures: true);

    expect($batch->refresh()->status)->toBe('complete');
});

it('ImportProgress fails a pending batch from failed() with no organization bound and leaves a complete one', function (): void {
    $pending = ImportBatch::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->owner->id]);
    $complete = ImportBatch::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $this->owner->id, 'status' => 'complete']);

    new ParseImportBatch($pending->id, $this->organization->id, $this->owner->id)->failed(new RuntimeException('boom'));
    new ParseImportBatch($complete->id, $this->organization->id, $this->owner->id)->failed(new RuntimeException('boom'));

    expect(ImportBatch::withoutOrganizationScope()->findOrFail($pending->id)->status)->toBe('failed')
        ->and(ImportBatch::withoutOrganizationScope()->findOrFail($complete->id)->status)->toBe('complete');
});

it('ImportProgress ends a batch whose upload is gone as failed', function (): void {
    $batch = uploadedImport($this->owner, $this->organization, "email,role\n");
    $batch->forceFill(['temp_upload_id' => null])->save();

    runImport($batch, $this->owner);

    expect($batch->refresh()->status)->toBe('failed');
});
