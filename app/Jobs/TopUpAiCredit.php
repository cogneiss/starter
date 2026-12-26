<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\RunAiAutoTopUp;
use App\Contracts\OrganizationAware;
use App\Models\Organization;
use App\Queue\Middleware\WithOrganizationContext;
use App\Support\OrganizationContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;

/**
 * One automatic top-up run for one organization. One try, because the next
 * sweep is the retry and the action resumes where a crash left off. Unique per
 * organization, for a finite time, so a slow Stripe call is not met by a second
 * run. An archived organization is bound too, so its open charge can be closed.
 */
#[Tries(1)]
#[UniqueFor(600)]
final class TopUpAiCredit implements OrganizationAware, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $organizationId) {}

    public function organizationId(): string
    {
        return $this->organizationId;
    }

    public function uniqueId(): string
    {
        return $this->organizationId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new WithOrganizationContext(withTrashed: true)];
    }

    public function handle(RunAiAutoTopUp $run, OrganizationContext $context): void
    {
        $organization = $context->get();

        if ($organization instanceof Organization) {
            $run->handle($organization);
        }
    }
}
