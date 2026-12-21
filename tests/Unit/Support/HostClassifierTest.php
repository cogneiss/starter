<?php

declare(strict_types=1);

use App\Enums\HostKind;
use App\Support\HostClassifier;

beforeEach(function (): void {
    config()->set('app.url', 'http://starter.test');
    config()->set('organizations.apex_hosts', []);
});

it('classifies a host', function (string $host, HostKind $kind): void {
    expect(resolve(HostClassifier::class)->classify($host))->toBe($kind);
})->with([
    'apex' => ['starter.test', HostKind::Apex],
    'apex upper case' => ['STARTER.TEST', HostKind::Apex],
    'apex with port' => ['starter.test:8000', HostKind::Apex],
    'apex trailing dot' => ['starter.test.', HostKind::Apex],
    'subdomain' => ['acme.starter.test', HostKind::OrganizationSubdomain],
    'subdomain upper case with port' => ['ACME.Starter.test:8443', HostKind::OrganizationSubdomain],
    'reserved label' => ['www.starter.test', HostKind::Unknown],
    'reserved by route segment' => ['login.starter.test', HostKind::Unknown],
    'nested labels' => ['a.b.starter.test', HostKind::Unknown],
    'custom domain' => ['app.customer.com', HostKind::CustomDomain],
    'look-alike suffix' => ['evilstarter.test', HostKind::CustomDomain],
    'ipv4' => ['127.0.0.1', HostKind::Unknown],
    'ipv4 with port' => ['127.0.0.1:8000', HostKind::Unknown],
    'ipv6' => ['[::1]', HostKind::Unknown],
    'ipv6 with port' => ['[::1]:8000', HostKind::Unknown],
    'empty' => ['', HostKind::Unknown],
    'only a port' => [':8000', HostKind::Unknown],
]);

it('treats every configured apex host as the application', function (): void {
    config()->set('organizations.apex_hosts', ['www.starter.test', 'Marketing.example', 7]);

    $classifier = resolve(HostClassifier::class);

    expect($classifier->classify('www.starter.test'))->toBe(HostKind::Apex)
        ->and($classifier->classify('marketing.example'))->toBe(HostKind::Apex)
        ->and($classifier->classify('acme.marketing.example'))->toBe(HostKind::OrganizationSubdomain)
        ->and($classifier->classify('acme.starter.test'))->toBe(HostKind::OrganizationSubdomain);
});
