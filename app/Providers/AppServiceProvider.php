<?php

declare(strict_types=1);

namespace App\Providers;

use App\Auth\Contracts\OrganizationResolver;
use App\Auth\Resolvers\DomainOrganizationResolver;
use App\Auth\Resolvers\SessionOrganizationResolver;
use App\Auth\Resolvers\SingleOrganizationResolver;
use App\Auth\Resolvers\SubdomainOrganizationResolver;
use App\Billing\BillingGateway;
use App\Billing\CashierBillingGateway;
use App\Billing\PlanSeatGuard;
use App\Billing\StripeSeatSync;
use App\Contracts\AnalyticsReporter;
use App\Contracts\ErrorReporter;
use App\Contracts\FileScanner;
use App\Contracts\NullSeatSync;
use App\Contracts\SeatGuard;
use App\Contracts\SeatSync;
use App\Contracts\SmsSender;
use App\Contracts\UnlimitedSeatGuard;
use App\Domains\LooksUpTxtRecords;
use App\Domains\NativeTxtLookup;
use App\Enums\KnownFeatures;
use App\Exceptions\DisposableEmailException;
use App\Exceptions\RegistrationClosedException;
use App\Listeners\DispatchWebhookEvents;
use App\Listeners\RecordAnalyticsEvent;
use App\Listeners\RecordModelActivity;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\User;
use App\Resources\ResourceRegistry;
use App\Resources\SyncKnowledgeIndex;
use App\Support\Analytics\NullAnalyticsReporter;
use App\Support\Analytics\PostHogReporter;
use App\Support\ApiDocs\ResourceDocument;
use App\Support\CrossOrganizationPermissionRegistrar;
use App\Support\Health\Checks\DatabaseCheck;
use App\Support\Health\Checks\DebugModeCheck;
use App\Support\Health\Checks\DiskCheck;
use App\Support\Health\Checks\QueueCheck;
use App\Support\Health\Checks\ScheduleCheck;
use App\Support\HostClassifier;
use App\Support\OrganizationContext;
use App\Support\OrganizationDatabaseChannel;
use App\Support\Reporting\NullErrorReporter;
use App\Support\Reporting\SentryErrorReporter;
use App\Support\RowSecurity;
use App\Support\Scanners\NullScanner;
use App\Support\Socialite\MicrosoftProvider;
use App\Support\UserFriendlyExceptionRegistrar;
use App\Webhooks\NativeHostnameResolver;
use App\Webhooks\ResolvesHostnames;
use Dedoc\Scramble\Scramble;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\NotPwnedVerifier;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Cashier;
use Laravel\Pennant\Feature;
use Laravel\Sanctum\Sanctum;
use SocialiteProviders\Manager\SocialiteWasCalled;
use Spatie\Health\Checks\Checks\CacheCheck;
use Spatie\Health\Facades\Health;
use Spatie\Permission\PermissionRegistrar;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * @var array<string, class-string<OrganizationResolver>>
     */
    private const array RESOLVERS = [
        'session' => SessionOrganizationResolver::class,
        'subdomain' => SubdomainOrganizationResolver::class,
        'single' => SingleOrganizationResolver::class,
        'domain' => DomainOrganizationResolver::class,
    ];

    public function register(): void
    {
        Cashier::ignoreRoutes();
        Cashier::useCustomerModel(Organization::class);
        Cashier::useSubscriptionModel(Subscription::class);
        Cashier::useSubscriptionItemModel(SubscriptionItem::class);

        if (config()->boolean('billing.tax.enabled')) {
            Cashier::calculateTaxes();
        }

        $this->app->bind(BillingGateway::class, CashierBillingGateway::class);

        $this->app->bind(SeatGuard::class, UnlimitedSeatGuard::class);
        $this->app->bind(SeatSync::class, NullSeatSync::class);

        $this->app->extend(SeatGuard::class, fn (SeatGuard $guard, Application $app): SeatGuard => config()->boolean('billing.enabled') ? $app->make(PlanSeatGuard::class) : $guard);
        $this->app->extend(SeatSync::class, fn (SeatSync $sync, Application $app): SeatSync => config()->boolean('billing.enabled') ? $app->make(StripeSeatSync::class) : $sync);

        $this->app->singleton(OrganizationContext::class);
        $this->app->singleton(HostClassifier::class);

        $scanner = config()->array('uploads.scanners')[config()->string('uploads.scanner')] ?? NullScanner::class;

        $this->app->bind(FileScanner::class, is_string($scanner) ? $scanner : NullScanner::class);

        $this->app->bind(function (Application $app): SmsSender {
            $sender = $app->make(config()->string('phone.verification.drivers.'.config()->string('phone.verification.driver')));
            assert($sender instanceof SmsSender);

            return $sender;
        });

        $this->app->singleton(ResourceRegistry::class);

        $this->app->bind(ResolvesHostnames::class, NativeHostnameResolver::class);

        $this->app->bind(LooksUpTxtRecords::class, NativeTxtLookup::class);

        $this->app->bind(
            OrganizationResolver::class,
            self::RESOLVERS[config()->string('organizations.resolver')] ?? SessionOrganizationResolver::class,
        );

        // Null unless a DSN is configured, so a clone with blank keys boots
        // clean and sends nothing anywhere.
        $this->app->singleton(ErrorReporter::class, fn (): ErrorReporter => config('services.sentry.dsn') === null
            ? new NullErrorReporter()
            : $this->app->make(SentryErrorReporter::class));

        // The SDK reads only SENTRY_RELEASE. Hand it the release services.php
        // resolved, git fallback included, so its events name the commit too.
        config()->set('sentry.release', config('services.sentry.release'));

        // Sanctum saves the token on every request, and each save is an audit
        // row. RecordApiTokenUse writes last_used_at at most once a minute.
        config()->set('sanctum.last_used_at', false);

        // Same shape as the error reporter: null unless a key is configured.
        $this->app->singleton(AnalyticsReporter::class, fn (): AnalyticsReporter => config('services.posthog.key') === null
            ? new NullAnalyticsReporter()
            : new PostHogReporter());
    }

    public function boot(): void
    {
        // Rebound here because the package registers its own after this
        // provider's register(), and the later binding wins.
        $this->app->forgetInstance(PermissionRegistrar::class);
        $this->app->singleton(PermissionRegistrar::class, CrossOrganizationPermissionRegistrar::class);

        // Set here, not in the routing callback in bootstrap/app.php: Laravel
        // skips that callback when routes are cached, which is how production
        // runs. Without it the address is the load balancer's, and an
        // organization's IP allowlist would compare against the wrong one.
        $trustedProxies = config('security.trusted_proxies');

        if (is_string($trustedProxies) && $trustedProxies !== '') {
            TrustProxies::at($trustedProxies === '*' ? '*' : explode(',', $trustedProxies));
        }

        UserFriendlyExceptionRegistrar::register(
            RegistrationClosedException::class,
            403,
            'Registration is closed. Ask the team for an invitation.',
        );

        UserFriendlyExceptionRegistrar::register(
            DisposableEmailException::class,
            403,
            'Use a permanent email address. Disposable inboxes are not accepted.',
        );

        Health::checks([
            DatabaseCheck::new(),
            CacheCheck::new()->name('cache'),
            QueueCheck::new(),
            ScheduleCheck::new(),
            DiskCheck::new(),
            DebugModeCheck::new(),
        ]);

        Sanctum::usePersonalAccessTokenModel(ApiToken::class);

        Event::listen(SocialiteWasCalled::class, static function (SocialiteWasCalled $event): void {
            $event->extendSocialite('microsoft', MicrosoftProvider::class);
        });

        // A disabled account's tokens stop working but stay, so enabling the
        // account again restores the integrations. This one callback covers
        // /api/v1 and /mcp.
        Sanctum::authenticateAccessTokensUsing(
            static fn (mixed $token, bool $isValid): bool => $isValid
                && $token instanceof ApiToken
                && $token->tokenable instanceof User
                && $token->tokenable->is_active,
        );

        // A worker keeps its database session between jobs, so the session's
        // settings are put back to what is bound (nothing, on a worker) when a
        // job ends, and a bypass the job left on is cleared. A sync job inside a
        // request keeps its own.
        Event::listen(
            [JobProcessed::class, JobFailed::class, JobExceptionOccurred::class],
            static function (JobProcessed|JobFailed|JobExceptionOccurred $event): void {
                $event->connectionName === 'sync' ? RowSecurity::resync() : RowSecurity::reset();
            },
        );

        // A rollback reverts the session settings made inside the transaction.
        Event::listen(TransactionRolledBack::class, static fn () => RowSecurity::resync());

        // The media package clears a model's media through the scoped relation,
        // which needs a bound organization the deleting caller may not have.
        OrganizationMembership::deleting(static fn (OrganizationMembership $membership) => $membership->purgeMedia());

        $this->configurePasswordDefaults();

        // Platform staff only. A flag on the user record rather than a
        // permission, so no organization role — however complete — grants it.
        Gate::define('platform', fn (User $user): bool => $user->is_super_admin);

        // The docs show only what `GET /api/v1` already tells a token holder, so
        // every active account may read them. A guest is sent to sign in by the
        // `auth` middleware in config/scramble.php.
        Gate::define('viewApiDocs', fn (User $user): bool => $user->is_active);

        // The `/api/v1` routes are generic, so the document is written from the
        // resource registry rather than inferred from them.
        Scramble::configure()
            ->withDocumentTransformers(ResourceDocument::class)
            ->expose(ui: '/docs/api', document: '/docs/api.json');

        Event::listen(
            ['eloquent.created: *', 'eloquent.updated: *', 'eloquent.deleted: *'],
            RecordModelActivity::class,
        );

        Event::listen(
            ['eloquent.created: *', 'eloquent.updated: *', 'eloquent.deleted: *'],
            RecordAnalyticsEvent::class,
        );

        Event::listen(
            ['eloquent.created: *', 'eloquent.updated: *', 'eloquent.deleted: *'],
            DispatchWebhookEvents::class,
        );

        Event::subscribe(SyncKnowledgeIndex::class);

        // Every stored notification carries the organization it was raised in.
        // Laravel resolves the `database` driver through the container, so the
        // stamping channel replaces it there rather than at each call site.
        Notification::resolved(function (ChannelManager $manager): void {
            $manager->extend('database', fn (): OrganizationDatabaseChannel => new OrganizationDatabaseChannel(
                resolve(OrganizationContext::class),
            ));
        });

        $this->optimizes(optimize: 'resource:cache', clear: 'resource:clear', key: 'resources');

        Feature::resolveScopeUsing(fn (): ?Organization => resolve(OrganizationContext::class)->get());

        foreach (KnownFeatures::cases() as $feature) {
            Feature::define(
                $feature->value,
                fn (?Organization $organization): bool => $feature->enabledFor($organization),
            );
        }

        // A plan's API tier is a string feature, so a billing integration can
        // move an organization between tiers without a deploy.
        Feature::define(
            KnownFeatures::API_RATE_TIER,
            fn (?Organization $organization): string => KnownFeatures::rateTierFor($organization),
        );
    }

    /**
     * Minimum length 8, plus the Have I Been Pwned range check when
     * `security.password_uncompromised` is on. The config is read when the
     * rule is built, not at boot.
     *
     * Known limit: Laravel's rule passes when HIBP is unreachable, so an
     * outage turns the check off rather than blocking sign-up. A slow HIBP
     * delays the request up to `security.password_uncompromised_timeout`
     * seconds and then lets the password through. Only the first
     * five characters of the SHA-1 hash leave the machine (k-anonymity).
     */
    private function configurePasswordDefaults(): void
    {
        $this->app->extend(
            UncompromisedVerifier::class,
            fn (UncompromisedVerifier $verifier, Application $app): NotPwnedVerifier => new NotPwnedVerifier(
                $app->make(HttpFactory::class),
                config()->integer('security.password_uncompromised_timeout'),
            ),
        );

        Password::defaults(function (): Password {
            $rule = Password::min(8);

            return config()->boolean('security.password_uncompromised')
                ? $rule->uncompromised(config()->integer('security.password_uncompromised_threshold'))
                : $rule;
        });
    }
}
