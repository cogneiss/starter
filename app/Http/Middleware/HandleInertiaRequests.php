<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\DiscoverJoinableOrganizations;
use App\Actions\ResolveBillingStanding;
use App\Actions\ResolveHelpTopic;
use App\Actions\VisibleAnnouncements;
use App\Data\AnnouncementData;
use App\Data\BillingStandingData;
use App\Data\CookieConsentData;
use App\Data\ImpersonatorData;
use App\Data\NotificationData;
use App\Data\OrganizationData;
use App\Data\UserData;
use App\Enums\KnownFeatures;
use App\Enums\MembershipStatus;
use App\Models\Announcement;
use App\Models\Organization;
use App\Models\User;
use App\Support\AiAvailability;
use App\Support\Analytics\CookieConsent;
use App\Support\Impersonation;
use App\Support\OrganizationContext;
use App\Support\TwoFactorPolicy;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

final class HandleInertiaRequests extends Middleware
{
    /**
     * How many unread notifications the panel shows without being opened.
     */
    private const int RECENT_NOTIFICATIONS = 5;

    /**
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Server rendering is opt-in and only for guests: the package treats a
     * disable condition as the whole answer, so the flag is read here too.
     *
     * @see https://inertiajs.com/server-side-rendering
     */
    public function handle(Request $request, Closure $next): Response
    {
        Inertia::disableSsr(fn (): bool => ! config()->boolean('inertia.ssr.enabled') || $request->user() !== null);

        return parent::handle($request, $next);
    }

    /**
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $user = $user instanceof User ? $user : null;

        $organization = resolve(OrganizationContext::class)->get();
        $organization = $organization instanceof Organization ? $organization : null;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'appUrl' => config('app.url'),
            ...$this->accountProps($user, $organization),
            ...$this->workspaceProps($request, $user, $organization),
            ...$this->localeProps(),
            ...$this->notificationProps($user, $organization),
            'cookieConsent' => new CookieConsentData(CookieConsent::required($request), CookieConsent::choice($request)),
        ];
    }

    /**
     * Who is signed in, where, and which organizations they can reach.
     *
     * @return array<string, mixed>
     */
    private function accountProps(?User $user, ?Organization $organization): array
    {
        return [
            'auth' => [
                'user' => $user instanceof User ? UserData::fromModel($user) : null,
            ],
            'organization' => $organization instanceof Organization ? OrganizationData::fromModel($organization) : null,
            'memberAvatarUrl' => fn (): ?string => $this->avatarFor($user, $organization),
            'organizations' => $user instanceof User ? $this->organizationsFor($user) : [],
            'joinableOrganizations' => fn (): bool => $user instanceof User && resolve(DiscoverJoinableOrganizations::class)->offersAny($user),
            'impersonating' => $this->impersonating(),
        ];
    }

    /**
     * What the shell around every page shows for this organization.
     *
     * @return array<string, mixed>
     */
    private function workspaceProps(Request $request, ?User $user, ?Organization $organization): array
    {
        return [
            'announcements' => $user instanceof User && $organization instanceof Organization
                ? $this->announcementsFor($user, $organization)
                : [],
            'billing' => new BillingStandingData(config()->boolean('billing.enabled'), resolve(ResolveBillingStanding::class)->handle($organization)),
            'twoFactorDeadline' => fn (): ?string => $user instanceof User && $organization instanceof Organization && ! $user->hasEnabledTwoFactorAuthentication()
                ? resolve(TwoFactorPolicy::class)->deadline($user, $organization)?->toIso8601String()
                : null,
            'aiAssist' => $user instanceof User && $organization instanceof Organization
                && ! AiAvailability::killed()
                && KnownFeatures::AiAssistEnabled->enabledFor($organization),
            'helpTopic' => $user instanceof User
                ? resolve(ResolveHelpTopic::class)->handle($request->route()?->getName())
                : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function localeProps(): array
    {
        return [
            'locale' => app()->getLocale(),
            'supportedLocales' => config()->array('app.supported_locales'),
            'translations' => $this->translations(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function notificationProps(?User $user, ?Organization $organization): array
    {
        $unread = $user instanceof User && $organization instanceof Organization
            ? $this->unreadForOrganization($user, $organization)
            : null;

        return [
            'unreadNotifications' => $unread instanceof Builder ? $unread->count() : 0,
            'recentNotifications' => $unread instanceof Builder ? $this->recent($unread) : [],
        ];
    }

    /**
     * The user's unread notifications inside one organization.
     *
     * The tenant is a where clause on the query, not a check on the rows that
     * come back: a person who belongs to two organizations must not carry the
     * first one's unread count into the second, and a count is not something
     * you can filter after the fact.
     *
     * @return Builder<DatabaseNotification>
     */
    private function unreadForOrganization(User $user, Organization $organization): Builder
    {
        return $user->unreadNotifications()
            ->getQuery()
            ->where('organization_id', $organization->id);
    }

    /**
     * Active announcements for this organization the user has not dismissed:
     * one query, with the audience and the dismissal both in its where clause.
     *
     * @return array<int, AnnouncementData>
     */
    private function announcementsFor(User $user, Organization $organization): array
    {
        return resolve(VisibleAnnouncements::class)
            ->handle($organization->id, $user)
            ->latest('starts_at')
            ->get()
            ->map(fn (Announcement $announcement): AnnouncementData => AnnouncementData::fromModel($announcement))
            ->all();
    }

    /**
     * The avatar the user set for their membership of this organization.
     */
    private function avatarFor(?Authenticatable $user, ?Organization $organization): ?string
    {
        if (! $user instanceof User || ! $organization instanceof Organization) {
            return null;
        }

        return $organization->memberships()
            ->where('user_id', $user->id)
            ->with('media')
            ->first()
            ?->avatarUrl();
    }

    /**
     * The newest few of them, as the panel renders them.
     *
     * @param  Builder<DatabaseNotification>  $unread
     * @return array<int, NotificationData>
     */
    private function recent(Builder $unread): array
    {
        return $unread->clone()
            ->latest()
            ->take(self::RECENT_NOTIFICATIONS)
            ->get()
            ->map(fn (DatabaseNotification $notification): NotificationData => NotificationData::fromModel($notification))
            ->all();
    }

    /**
     * The active locale's interface strings, flattened to the dotted keys the
     * client asks for.
     *
     * The PHP files stay the single source. A locale with no file of its own
     * ships an empty map rather than another locale's words, so a missing
     * translation shows as its key on the screen instead of quietly reading
     * back in English.
     *
     * @return array<string, string>
     */
    private function translations(): array
    {
        // The loader rather than `Lang::get()`: `get()` reads the fallback
        // locale's file when the active one has no answer, which is exactly the
        // quiet English that must not reach the screen.
        $messages = Lang::getLoader()->load(app()->getLocale(), 'ui');

        /** @var array<string, string> $flattened */
        $flattened = Arr::dot($messages);

        return $flattened;
    }

    /**
     * Shared whenever the session is impersonating, so the Stop button survives
     * an impersonator who can no longer be loaded; the name is null then.
     */
    private function impersonating(): ?ImpersonatorData
    {
        $impersonation = resolve(Impersonation::class);

        if (! $impersonation->active()) {
            return null;
        }

        $impersonator = $impersonation->impersonator();

        return $impersonator instanceof User
            ? ImpersonatorData::fromModel($impersonator)
            : new ImpersonatorData(id: (string) $impersonation->impersonatorId(), name: null);
    }

    /**
     * The organizations the user may switch to.
     *
     * @return array<int, OrganizationData>
     */
    private function organizationsFor(User $user): array
    {
        return $user->organizations()
            ->wherePivot('status', MembershipStatus::Active->value)
            ->orderBy('name')
            ->get()
            ->map(fn (Organization $organization): OrganizationData => OrganizationData::fromModel($organization))
            ->all();
    }
}
