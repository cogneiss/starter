<?php

declare(strict_types=1);

use App\Enums\KnownFeatures;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

/**
 * Every credential a fresh clone does not have. Blanked through the config layer
 * rather than by editing `.env`, because the suite must never depend on, or
 * mutate, the environment file of whoever is running it.
 *
 * @return list<string>
 */
function optionalCredentials(): array
{
    return [
        'services.postmark.key',
        'services.resend.key',
        'services.ses.key',
        'services.ses.secret',
        'services.google.client_id',
        'services.google.client_secret',
        'services.github.client_id',
        'services.github.client_secret',
        'services.microsoft.client_id',
        'services.microsoft.client_secret',
        'services.slack.notifications.bot_user_oauth_token',
        'services.slack.notifications.channel',
        'mail.mailers.smtp.username',
        'mail.mailers.smtp.password',
        'filesystems.disks.s3.key',
        'filesystems.disks.s3.secret',
        'filesystems.disks.s3.bucket',
    ];
}

/**
 * The pages this kit defines that a browser can reach without a parameter, read
 * from the router so a page added tomorrow is covered the day it lands. Only
 * routes declared in `routes/web.php` — Fortify and the local tooling packages
 * register their own, and their JSON endpoints are not pages.
 *
 * @return list<string>
 */
function ownPageUris(bool $guest): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => in_array('GET', $route->methods(), true))
        ->reject(fn (RoutingRoute $route): bool => str_contains($route->uri(), '{'))
        ->filter(fn (RoutingRoute $route): bool => declaredInWebRoutes($route))
        // The API routes are pages for tokens, not browsers, and an `auth:sanctum`
        // request mid-sweep would switch the default guard for the rest of it.
        ->filter(fn (RoutingRoute $route): bool => in_array('web', $route->gatherMiddleware(), true))
        // `MakeResourceEndToEndTest` generates a Widget resource into
        // routes/web.php and takes it out again. A parallel worker that boots
        // mid-generation sees pages this kit does not ship, whose permissions
        // were never seeded here.
        ->reject(fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'widgets'))
        // `csrf-token` is reachable by GET but renders nothing: it reissues the
        // session cookie and answers 204, which is the right answer for it and
        // the wrong shape for a page assertion.
        ->reject(fn (RoutingRoute $route): bool => $route->getName() === 'csrf-token')
        // The TLS "ask" endpoint answers for a named host, not as a page: with no
        // `domain` query it is a 404 by design (`DomainCheckController`).
        ->reject(fn (RoutingRoute $route): bool => $route->getName() === 'well-known.domain-check')
        ->filter(fn (RoutingRoute $route): bool => in_array('guest', $route->gatherMiddleware(), true) === $guest)
        ->map(fn (RoutingRoute $route): string => '/'.mb_ltrim($route->uri(), '/'))
        ->unique()
        ->values()
        ->all();
}

function declaredInWebRoutes(RoutingRoute $route): bool
{
    $action = $route->getAction('uses');

    if ($action instanceof Closure) {
        return new ReflectionFunction($action)->getFileName() === base_path('routes/web.php');
    }

    return is_string($action) && str_starts_with($action, 'App\\Http\\Controllers\\');
}

beforeEach(function (): void {
    foreach (optionalCredentials() as $key) {
        config()->set($key, '');
    }
});

it('serves every guest page with no third-party credentials', function (): void {
    $uris = ownPageUris(guest: true);

    expect($uris)->not->toBeEmpty();

    foreach ($uris as $uri) {
        $this->get($uri)->assertOk();
    }
});

it('serves every authenticated page with no third-party credentials', function (): void {
    $user = User::factory()->forOrganization(Organization::factory()->create())->create();

    // The assistant ships behind a flag that is off by default, and a flagged-off
    // page is a 404. Switched on, the sweep proves it also renders with no key.
    config()->set('features.defaults.'.KnownFeatures::AiAssistEnabled->value, true);

    // Everything but the page that exists to be shown before verification (a
    // verified user is redirected away from it) and the admin control plane,
    // which answers 404 to anyone without the platform gate and is swept below.
    $uris = array_values(array_diff(ownPageUris(guest: false), ['/verify-email', '/admin', '/admin/announcements/create', '/admin/ai-credits/create', '/admin/settings', '/admin/waitlist', '/admin/revenue', '/admin/revenue/pdf', '/settings/billing', '/pricing']));

    expect($uris)->not->toBeEmpty();

    $statuses = [];

    foreach ($uris as $uri) {
        // Passkeys and two-factor sit behind password confirmation; without the
        // marker they redirect for a reason that has nothing to do with keys.
        $statuses[$uri] = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get($uri)
            ->status();
    }

    expect($statuses)->toBe(array_fill_keys($uris, 200));

    // Billing is off with no Stripe keys, and the page answers 404 by design (BillingPageTest covers it switched on).
    $this->actingAs($user)->get('/settings/billing')->assertNotFound();
    $this->actingAs($user)->get('/pricing')->assertNotFound();
});

it('serves the admin control plane with no third-party credentials', function (): void {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)->get('/admin')->assertOk();
    $this->actingAs($admin)->get('/admin/announcements/create')->assertOk();
    $this->actingAs($admin)->get('/admin/ai-credits/create')->assertOk();
    $this->actingAs($admin)->get('/admin/settings')->assertOk();
    $this->actingAs($admin)->get('/admin/waitlist')->assertOk();
    $this->actingAs($admin)->get('/admin/revenue')->assertNotFound();
    $this->actingAs($admin)->get('/admin/revenue/pdf')->assertNotFound();
});

it('serves the verification notice with no third-party credentials', function (): void {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get('/verify-email')->assertOk();
});
