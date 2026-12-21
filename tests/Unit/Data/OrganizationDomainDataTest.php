<?php

declare(strict_types=1);

use App\Data\OrganizationDomainData;
use App\Models\OrganizationDomain;

it('points a custom host at the application host', function (): void {
    config()->set('app.url', 'https://starter.test');

    $data = OrganizationDomainData::fromModel(OrganizationDomain::factory()->host()->create());

    expect($data->cnameTarget)->toBe('starter.test');
});

it('has no CNAME target when the application url names no host', function (): void {
    config()->set('app.url', 'not a url');

    $data = OrganizationDomainData::fromModel(OrganizationDomain::factory()->host()->create());

    expect($data->cnameTarget)->toBeNull();
});

it('has no CNAME target for an email domain', function (): void {
    $data = OrganizationDomainData::fromModel(OrganizationDomain::factory()->create());

    expect($data->cnameTarget)->toBeNull();
});
