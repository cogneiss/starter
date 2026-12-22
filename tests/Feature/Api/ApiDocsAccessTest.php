<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Models\Organization;
use App\Models\User;
use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;

function docsReader(array $attributes = []): User
{
    $organization = Organization::factory()->create();

    return User::factory()->forOrganization($organization)->create($attributes);
}

/**
 * The response's policy as directive => tokens, with the per-request nonce
 * replaced by one fixed token so two responses can be compared.
 *
 * @return array<string, list<string>>
 */
function docsPolicy(TestResponse $response): array
{
    $header = (string) $response->headers->get('Content-Security-Policy');
    $directives = [];

    foreach (explode(';', (string) preg_replace("/'nonce-[^']+'/", "'nonce-fixed'", $header)) as $directive) {
        $tokens = preg_split('/\s+/', mb_trim($directive), -1, PREG_SPLIT_NO_EMPTY);
        $name = (string) array_shift($tokens);
        $directives[$name] = $tokens;
    }

    return $directives;
}

function docsView(): string
{
    return (string) file_get_contents(resource_path('views/vendor/scramble/docs.blade.php'));
}

it('a guest is redirected from the docs page to sign in', function (): void {
    $this->get('/docs/api')->assertRedirect(route('login'));
});

it('a guest is redirected from the docs document to sign in', function (): void {
    $this->get('/docs/api.json')->assertRedirect(route('login'));
});

it('a signed-in user can open the docs page', function (): void {
    $this->actingAs(docsReader())->get('/docs/api')->assertOk()->assertSee('<elements-api', false);
});

it('a signed-in user can read the docs document', function (): void {
    $response = $this->actingAs(docsReader())->get('/docs/api.json')->assertOk();

    expect($response->json('openapi'))->toStartWith('3.1');
});

it('the docs routes are gone when api docs are disabled', function (): void {
    config(['api.docs_enabled' => false]);

    $this->actingAs(docsReader());

    $this->get('/docs/api')->assertNotFound();
    $this->get('/docs/api.json')->assertNotFound();
});

it('a guest gets 404 when api docs are disabled', function (): void {
    config(['api.docs_enabled' => false]);

    $this->get('/docs/api')->assertNotFound();
    $this->get('/docs/api.json')->assertNotFound();
});

it('the docs routes carry web, auth, two-factor and the docs gate', function (): void {
    foreach (['docs/api', 'docs/api.json'] as $uri) {
        $route = collect(resolve(Router::class)->getRoutes()->getRoutes())
            ->first(fn (Route $route): bool => $route->uri() === $uri);

        expect($route)->not->toBeNull()
            ->and($route->gatherMiddleware())->toContain('web', 'auth', RestrictedDocsAccess::class)
            ->and(resolve(Router::class)->gatherRouteMiddleware($route))->toContain(EnsureTwoFactorEnabled::class);
    }
});

it('a user the docs gate denies gets 403', function (): void {
    Gate::define('viewApiDocs', fn (User $user): bool => false);

    $this->actingAs(docsReader());

    $this->get('/docs/api')->assertForbidden();
    $this->get('/docs/api.json')->assertForbidden();
});

it('an inactive user is not served the docs', function (): void {
    $user = docsReader(['is_active' => false]);

    foreach (['/docs/api', '/docs/api.json'] as $uri) {
        $this->actingAs($user)->get($uri)->assertRedirect(route('login'));
    }
});

it('other pages do not allow the docs sources', function (): void {
    $response = $this->actingAs(docsReader())->get('/dashboard')->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->not->toBeNull()->not->toContain('unpkg.com');
});

it('the docs policy changes only script and style directives', function (): void {
    $this->actingAs(docsReader());

    $dashboard = docsPolicy($this->get('/dashboard')->assertOk());
    $docs = docsPolicy($this->get('/docs/api')->assertOk());

    $changeable = array_flip(['script-src', 'style-src', 'style-src-elem', 'style-src-attr']);

    expect($dashboard)->toHaveKey('script-src')
        ->and(array_diff_key($docs, $changeable))->toBe(array_diff_key($dashboard, $changeable));
});

it('the docs policy adds only the allowed sources', function (): void {
    $this->actingAs(docsReader());

    $dashboard = docsPolicy($this->get('/dashboard')->assertOk());
    $docs = docsPolicy($this->get('/docs/api')->assertOk());

    expect(array_diff($docs['script-src'], $dashboard['script-src'], ['https://unpkg.com']))->toBe([]);

    foreach (['style-src', 'style-src-elem', 'style-src-attr'] as $directive) {
        $added = array_diff($docs[$directive] ?? [], $dashboard[$directive] ?? [], ['https://unpkg.com', "'unsafe-inline'"]);

        expect(preg_grep("/^'sha256-[^']+'$/", $added, PREG_GREP_INVERT))->toBe([]);
    }

    expect(array_merge(...array_values($docs)))->not->toContain("'unsafe-eval'");
});

it('the published docs view pins Elements with integrity', function (): void {
    preg_match_all('/<(?:script|link)\b[^>]*unpkg\.com[^>]*>/', docsView(), $matches);

    expect($matches[0])->toHaveCount(2);

    foreach ($matches[0] as $tag) {
        expect($tag)->toContain('@stoplight/elements@8.4.2/')
            ->toMatch('/\sintegrity="sha384-[A-Za-z0-9+\/=]+"/')
            ->toContain('crossorigin="anonymous"');
    }
});

it('inline blocks of the docs view carry the nonce', function (): void {
    preg_match_all('/<(?:script|style)\b[^>]*>/', docsView(), $matches);

    $inline = array_values(array_filter($matches[0], fn (string $tag): bool => preg_match('/\ssrc=/', $tag) !== 1));

    expect($inline)->not->toBeEmpty();

    foreach ($inline as $tag) {
        expect($tag)->toContain('nonce="{{ Vite::cspNonce() }}"');
    }
});

it('try it sends no cookies', function (): void {
    expect(config('scramble.renderers.elements.tryItCredentialsPolicy'))->toBe('omit');

    $this->actingAs(docsReader())->get('/docs/api')->assertOk()->assertSee('tryItCredentialsPolicy="omit"', false);
});

it('the docs page keeps try it tokens out of local storage', function (): void {
    $html = (string) $this->actingAs(docsReader())->get('/docs/api')->assertOk()->getContent();

    $guard = mb_strpos($html, "const prefix = 'TryIt_';");
    $bundle = mb_strpos($html, '<script src="https://unpkg.com/');

    expect($guard)->toBeInt()
        ->and($bundle)->toBeInt()
        ->and($guard)->toBeLessThan($bundle)
        ->and($html)->toContain('Storage.prototype.setItem = function');
});
