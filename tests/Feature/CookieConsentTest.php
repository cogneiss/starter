<?php

declare(strict_types=1);

use App\Actions\SeedOrganizationRoles;
use App\Contracts\AnalyticsReporter;
use App\Enums\CookieConsentChoice;
use App\Jobs\SendAnalyticsEvent;
use App\Models\Organization;
use App\Models\SavedSearch;
use App\Models\User;
use App\Support\Analytics\CookieConsent;
use App\Support\Analytics\PostHogReporter;
use App\Support\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->member = User::factory()->forOrganization($this->organization)->create();

    // Bound after the fixtures, so only the request under test can queue an event.
    config()->set('services.posthog.key', 'phc_test');
    $this->app->instance(AnalyticsReporter::class, new PostHogReporter());
    Queue::fake();
});

/**
 * Creates a tracked model the way a queue worker does: outside any request, so
 * with no session.
 */
function createTrackedModelWithoutSession(): void
{
    app()->instance('request', Request::create('/'));

    resolve(OrganizationContext::class)->runAs(test()->organization, fn () => SavedSearch::factory()->create([
        'organization_id' => test()->organization->id,
        'user_id' => test()->member->id,
    ]));
}

/**
 * Creates a tracked model through a request that has a session.
 */
function createSavedSearch(?string $cookie, bool $dnt = false): void
{
    $request = test()->actingAs(test()->member);

    if ($cookie !== null) {
        $request = $request->withUnencryptedCookie(CookieConsent::COOKIE, $cookie);
    }

    if ($dnt) {
        $request = $request->withHeader('DNT', '1');
    }

    $request->post(route('saved-search.store'), [
        'resource' => 'organization-members',
        'name' => 'A view',
        'query' => ['q' => 'ada'],
    ])->assertRedirect();
}

it('queues no event for a session request until consent is granted', function (?string $cookie, int $queued): void {
    createSavedSearch($cookie);

    Queue::assertPushed(SendAnalyticsEvent::class, $queued);
})->with([
    'no cookie' => [null, 0],
    'denied' => ['denied', 0],
    'garbage' => ['garbage', 0],
    'granted' => ['granted', 1],
]);

it('queues nothing when consent is granted but the browser sends DNT: 1', function (): void {
    createSavedSearch('granted', dnt: true);

    Queue::assertNothingPushed();
});

it('counts one event after consent and none after withdrawal', function (): void {
    createSavedSearch('granted');
    Queue::assertPushed(SendAnalyticsEvent::class, 1);

    createSavedSearch('denied');
    Queue::assertPushed(SendAnalyticsEvent::class, 1);
});

it('still queues the event of an API write that has no session', function (): void {
    [, $bearer] = apiBearer($this->organization, ['read:organization-invitations', 'write:organization-invitations'], $this->member);
    resolve(SeedOrganizationRoles::class)->handle($this->organization);

    $this->withHeaders(['Authorization' => $bearer, 'Idempotency-Key' => (string) Str::uuid()])
        ->postJson('/api/v1/organization-invitations', ['email' => 'new@example.com', 'role' => 'Member'])
        ->assertCreated();

    Queue::assertPushed(SendAnalyticsEvent::class);
});

it('reads the choice back from the cookie', function (): void {
    $this->actingAs($this->member)
        ->withUnencryptedCookie(CookieConsent::COOKIE, 'granted')
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('cookieConsent.required', true)
            ->where('cookieConsent.choice', CookieConsentChoice::Granted->value));
});

it('shares no choice and a required banner before anyone answers', function (): void {
    $this->actingAs($this->member)
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('cookieConsent.required', true)
            ->where('cookieConsent.choice', null));
});

it('requires no banner without a key', function (): void {
    config()->set('services.posthog.key');

    $this->actingAs($this->member)
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('cookieConsent.required', false));
});

it('requires no banner under Do Not Track', function (): void {
    $this->actingAs($this->member)
        ->withHeader('DNT', '1')
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('cookieConsent.required', false));
});

it('carries the denied answer of a browser request into the work it queues', function (): void {
    Route::middleware('web')->get('/_consent-probe', function (): array {
        app()->instance('consent.dehydrated', Context::dehydrate());

        return ['allowed' => Context::getHidden(CookieConsent::CONTEXT_KEY)];
    });

    $this->actingAs($this->member)
        ->withUnencryptedCookie(CookieConsent::COOKIE, 'denied')
        ->get('/_consent-probe')
        ->assertJson(['allowed' => false]);

    expect(Context::getHidden(CookieConsent::CONTEXT_KEY))->toBeNull();

    // The worker: a fresh process, no session, the context the job was queued with.
    Context::flush();
    Context::hydrate(resolve('consent.dehydrated'));
    Queue::fake();

    createTrackedModelWithoutSession();

    Queue::assertNothingPushed();
});

it('carries a granted answer into queued work, and DNT cancels it', function (?string $dnt, int $queued): void {
    Route::middleware('web')->get('/_consent-probe', function (): array {
        app()->instance('consent.dehydrated', Context::dehydrate());

        return [];
    });

    $request = $this->actingAs($this->member)->withUnencryptedCookie(CookieConsent::COOKIE, 'granted');

    if ($dnt !== null) {
        $request = $request->withHeader('DNT', $dnt);
    }

    $request->get('/_consent-probe');

    Context::flush();
    Context::hydrate(resolve('consent.dehydrated'));
    Queue::fake();

    createTrackedModelWithoutSession();

    Queue::assertPushed(SendAnalyticsEvent::class, $queued);
})->with([
    'granted' => [null, 1],
    'granted with DNT' => ['1', 0],
]);

it('still sends work that has no browser behind it', function (): void {
    Context::flush();
    Queue::fake();

    createTrackedModelWithoutSession();

    Queue::assertPushed(SendAnalyticsEvent::class, 1);
});

it('expires the consent cookie on logout so the next person is asked', function (): void {
    $this->actingAs($this->member)
        ->withUnencryptedCookie(CookieConsent::COOKIE, 'granted')
        ->post(route('logout'))
        ->assertRedirect('/')
        ->assertCookieExpired(CookieConsent::COOKIE);
});
