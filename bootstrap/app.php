<?php

declare(strict_types=1);

use App\Contracts\ErrorReporter;
use App\Exceptions\OrganizationContextMissing;
use App\Http\Controllers\HealthController;
use App\Http\Middleware\EndImpersonationWithoutGrant;
use App\Http\Middleware\EnforceOrganizationIdleTimeout;
use App\Http\Middleware\EnforceOrganizationNetworkPolicy;
use App\Http\Middleware\EnsureApiDocsEnabled;
use App\Http\Middleware\EnsureOrganizationInGoodStanding;
use App\Http\Middleware\EnsureStripeWebhookConfigured;
use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ForbiddenDuringImpersonation;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleBrand;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HonorDoNotTrack;
use App\Http\Middleware\ProtectPublicForm;
use App\Http\Middleware\ReadOnlyWhileImpersonating;
use App\Http\Middleware\RedirectCustomDomainToApex;
use App\Http\Middleware\RedirectIfNotOnboarded;
use App\Http\Middleware\RequireOrganization;
use App\Http\Middleware\ResolveOrganization;
use App\Http\Middleware\SetContentSecurityPolicy;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\ThrottleFailedApiAuthentication;
use App\Support\MissingOrganizationResponse;
use App\Support\UserFriendlyExceptionRegistrar;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
        then: function (): void {
            // No middleware group on purpose: the endpoint must answer while
            // the database is down, and the web group's session store is the
            // database.
            Route::get('health', HealthController::class)->name('health');
        },
    )
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        // The authorization endpoint runs the same stack a page does, so the
        // organization is resolved and the permission gates read from it.
        ['middleware' => ['web', 'auth']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'cookie_consent']);

        $middleware->web(append: [
            SetContentSecurityPolicy::class,
            AuthenticateSession::class,
            EnsureUserIsActive::class,
            ReadOnlyWhileImpersonating::class,
            HandleAppearance::class,
            SetLocale::class,
            HonorDoNotTrack::class,
            ResolveOrganization::class,
            EnsureOrganizationInGoodStanding::class,
            EndImpersonationWithoutGrant::class,
            EnforceOrganizationNetworkPolicy::class,
            EnforceOrganizationIdleTimeout::class,
            HandleBrand::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ],
            prepend: [
                RedirectCustomDomainToApex::class,
            ]);

        // Route model binding queries organization-scoped models, so the
        // organization has to be resolved before the bindings are substituted.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResolveOrganization::class,
        );

        // A disabled docs page is a 404 for a guest too, not a sign-in redirect.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: EnsureApiDocsEnabled::class,
        );

        // The failed-attempt limiter must wrap authentication to see its 401.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: ThrottleFailedApiAuthentication::class,
        );

        // Stripe cannot send a CSRF token; the signature is the proof.
        $middleware->preventRequestForgery(except: ['stripe/webhook']);

        $middleware->alias([
            'organization' => RequireOrganization::class,
            'not-impersonating' => ForbiddenDuringImpersonation::class,
            'two-factor' => EnsureTwoFactorEnabled::class,
            'onboarded' => RedirectIfNotOnboarded::class,
            'friction' => ProtectPublicForm::class,
            'billing-webhook' => EnsureStripeWebhookConfigured::class,
            'billing-standing' => EnsureOrganizationInGoodStanding::class,
            'api-docs' => EnsureApiDocsEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The API is JSON no matter what Accept header the client sent: a
        // failure must never come back as a redirect or an HTML page.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*', 'mcp') || $request->expectsJson(),
        );

        // A route model binding that runs with no organization bound is
        // answered like RequireOrganization would, and is not an error.
        $exceptions->dontReportWhen(
            fn (Throwable $throwable): bool => resolve(MissingOrganizationResponse::class)->handles($throwable, request()),
        );

        $exceptions->render(function (OrganizationContextMissing $exception, Request $request): ?Response {
            $missing = resolve(MissingOrganizationResponse::class);

            return $missing->handles($exception, $request) ? $missing->for($request) : null;
        });

        // Framework-reported errors flow to the configured reporter; report()
        // runs before respond(), so the reference id exists when the 500
        // payload is rendered.
        $exceptions->report(static function (Throwable $throwable): void {
            resolve(ErrorReporter::class)->report($throwable);
        });

        $exceptions->respond(
            fn (Response $response, Throwable $throwable, Request $request): Response => UserFriendlyExceptionRegistrar::respond($response, $throwable, $request),
        );
    })->create();
