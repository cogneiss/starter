<?php

declare(strict_types=1);

use App\Contracts\OrganizationAware;
use App\Models\Organization;
use App\Queue\Middleware\WithOrganizationContext;
use App\Support\OrganizationContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final readonly class ScopedJob implements OrganizationAware
{
    public function __construct(private ?string $organizationId) {}

    public function organizationId(): ?string
    {
        return $this->organizationId;
    }
}

it('binds the organization for the duration of the job', function (): void {
    $organization = Organization::factory()->create();

    $bound = new WithOrganizationContext()->handle(
        new ScopedJob($organization->id),
        fn (): ?string => resolve(OrganizationContext::class)->id(),
    );

    expect($bound)->toBe($organization->id)
        ->and(resolve(OrganizationContext::class)->id())->toBeNull();
});

it('runs the job unchanged when it carries no organization', function (): void {
    $bound = new WithOrganizationContext()->handle(
        new ScopedJob(null),
        fn (): ?string => resolve(OrganizationContext::class)->id(),
    );

    expect($bound)->toBeNull();
});

it('fails the job of an archived organization, unless the job asks for it', function (): void {
    $organization = Organization::factory()->create();
    $organization->delete();

    $job = new ScopedJob($organization->id);
    $bound = fn (): ?string => resolve(OrganizationContext::class)->id();

    expect(fn (): mixed => new WithOrganizationContext()->handle($job, $bound))->toThrow(ModelNotFoundException::class)
        ->and(new WithOrganizationContext(withTrashed: true)->handle($job, $bound))->toBe($organization->id);
});
