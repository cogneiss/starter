<?php

declare(strict_types=1);

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\File;

/**
 * The trusted proxy list must survive `route:cache`, which skips the routing
 * callback in bootstrap/app.php. The cache path is pointed at a file holding an
 * empty route table, so the application boots exactly as it does in production.
 */
beforeEach(function (): void {
    $this->routeCache = tempnam(sys_get_temp_dir(), 'routes');
    file_put_contents($this->routeCache, '<?php app(\'router\')->setCompiledRoutes(["compiled" => [[], [], [], []], "attributes" => []]);');

    putenv('APP_ROUTES_CACHE='.$this->routeCache);
    putenv('TRUSTED_PROXIES=10.0.0.1');
    $_ENV['TRUSTED_PROXIES'] = '10.0.0.1';
    $_SERVER['TRUSTED_PROXIES'] = '10.0.0.1';

    TrustProxies::flushState();
    $this->refreshApplication();
});

afterEach(function (): void {
    putenv('APP_ROUTES_CACHE');
    putenv('TRUSTED_PROXIES');
    unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
    File::delete($this->routeCache);
    TrustProxies::flushState();
});

it('reads the client address from X-Forwarded-For with routes cached and the proxy trusted', function (): void {
    expect($this->app->routesAreCached())->toBeTrue();

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->withHeader('X-Forwarded-For', '203.0.113.5')
        ->get('/nothing-here');

    expect(request()->ip())->toBe('203.0.113.5');
});

it('ignores X-Forwarded-For from a sender that is not a trusted proxy', function (): void {
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
        ->withHeader('X-Forwarded-For', '203.0.113.5')
        ->get('/nothing-here');

    expect(request()->ip())->toBe('198.51.100.9');
});
