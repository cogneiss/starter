<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationRoleRules;

it('cannot assign a role the organization does not have', function (): void {
    $organization = Organization::factory()->create();
    $actor = User::factory()->forOrganization($organization)->create();

    expect(resolve(OrganizationRoleRules::class)->canAssign($organization, $actor, 'No such role'))->toBeFalse();
});
