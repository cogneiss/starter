<?php

declare(strict_types=1);

use App\Ai\Blocks\BlockCollection;
use App\Http\Controllers\Admin\AdminAiCreditController;
use App\Http\Controllers\Admin\AdminAnnouncementController;
use App\Http\Controllers\Admin\AdminHealthController;
use App\Http\Controllers\Admin\AdminPlatformSettingController;
use App\Http\Controllers\Admin\AdminResourceController;
use App\Http\Controllers\Admin\AdminRevenueController;
use App\Http\Controllers\Admin\AdminRevenuePdfController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AdminWaitlistController;
use App\Http\Controllers\AiBlockController;
use App\Http\Controllers\AiConfirmController;
use App\Http\Controllers\AiDraftController;
use App\Http\Controllers\AiProposalController;
use App\Http\Controllers\AnnouncementDismissalController;
use App\Http\Controllers\ArchivedOrganizationController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BrowserSessionController;
use App\Http\Controllers\ChangelogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocController;
use App\Http\Controllers\DomainCheckController;
use App\Http\Controllers\FeatureController;
use App\Http\Controllers\GdprController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ImportDownloadController;
use App\Http\Controllers\ImportErrorReportController;
use App\Http\Controllers\ImportRetryController;
use App\Http\Controllers\ImportTemplateController;
use App\Http\Controllers\JoinableOrganizationController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\MemberAvatarController;
use App\Http\Controllers\NotificationBulkController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OrganizationAccessRequestController;
use App\Http\Controllers\OrganizationAiUsageController;
use App\Http\Controllers\OrganizationApiTokenController;
use App\Http\Controllers\OrganizationApiUsageController;
use App\Http\Controllers\OrganizationBillingCheckoutController;
use App\Http\Controllers\OrganizationBillingController;
use App\Http\Controllers\OrganizationBillingCreditAutoTopUpController;
use App\Http\Controllers\OrganizationBillingCreditPackController;
use App\Http\Controllers\OrganizationBillingPortalController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\OrganizationDomainController;
use App\Http\Controllers\OrganizationDomainVerifyController;
use App\Http\Controllers\OrganizationExportController;
use App\Http\Controllers\OrganizationExportDownloadController;
use App\Http\Controllers\OrganizationInvitationAcceptanceController;
use App\Http\Controllers\OrganizationInvitationController;
use App\Http\Controllers\OrganizationLeaveController;
use App\Http\Controllers\OrganizationLogoController;
use App\Http\Controllers\OrganizationMemberBulkController;
use App\Http\Controllers\OrganizationMemberController;
use App\Http\Controllers\OrganizationOwnershipTransferController;
use App\Http\Controllers\OrganizationRoleController;
use App\Http\Controllers\OrganizationSecurityController;
use App\Http\Controllers\OrganizationSwitchController;
use App\Http\Controllers\OrganizationTwoFactorPolicyController;
use App\Http\Controllers\OrganizationWebhookEndpointController;
use App\Http\Controllers\PhoneCodeController;
use App\Http\Controllers\PhoneVerificationController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\SavedSearchController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\SupportAccessGrantController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserEmailResetNotificationController;
use App\Http\Controllers\UserEmailVerificationController;
use App\Http\Controllers\UserEmailVerificationNotificationController;
use App\Http\Controllers\UserImpersonationController;
use App\Http\Controllers\UserLocaleController;
use App\Http\Controllers\UserMagicLinkController;
use App\Http\Controllers\UserNotificationPreferenceController;
use App\Http\Controllers\UserPasskeyController;
use App\Http\Controllers\UserPasswordController;
use App\Http\Controllers\UserProfileController;
use App\Http\Controllers\UserTwoFactorAuthenticationController;
use App\Http\Controllers\WaitlistController;
use App\Http\Controllers\WebhookDeliveryReplayController;
use App\Http\Middleware\EnsurePlatformAdmin;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', HomeController::class)->name('home');

// Public site... pages a search engine may index, and the two files that tell
// it where they are. The slug pattern keeps anything but a file name out.
Route::get('blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('blog/{slug}', [BlogController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('blog.show');
Route::get('legal/{document}', [LegalPageController::class, 'show'])->name('legal.show');
Route::get('features', [FeatureController::class, 'index'])->name('features.index');
Route::get('features/{slug}', [FeatureController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('features.show');
Route::get('docs', [DocController::class, 'index'])->name('docs.index');
Route::get('docs/{section}/{page}', [DocController::class, 'show'])
    ->where(['section' => '[a-z0-9-]+', 'page' => '[a-z0-9-]+'])
    ->name('docs.show');
Route::get('changelog', ChangelogController::class)->name('changelog');
Route::get('pricing', PricingController::class)->name('pricing');
Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('robots.txt', fn (): ResponseFactory|Response => response(
    "User-agent: *\nDisallow:\n\nSitemap: ".route('sitemap')."\n",
    headers: ['Content-Type' => 'text/plain'],
))->name('robots');

// Stripe's events. Outside auth and organization middleware: the signature
// is the credential, and the route answers 404 until a secret is configured.
Route::post('stripe/webhook', [StripeWebhookController::class, 'handleWebhook'])
    ->middleware('billing-webhook')
    ->name('billing.webhook');

// A fresh session token. An expired token is the one failure the browser can
// recover from on its own: it asks here, gets the cookie reissued, and offers
// the request again rather than telling a person to reload and retype.
Route::get('csrf-token', fn () => response()->noContent())->name('csrf-token');

// Passkey endpoints... a password manager reads this to find where a person
// enrolls and manages passkeys.
Route::get('.well-known/passkey-endpoints', fn () => response()->json([
    'enroll' => route('passkey.show'),
    'manage' => route('passkey.show'),
]))->name('well-known.passkeys');

// Custom-domain check... a reverse proxy asks this before it requests a
// certificate for a host: 200 for a verified custom domain, 404 otherwise.
Route::get('.well-known/starter-domain-check', DomainCheckController::class)
    ->middleware('throttle:60,1')
    ->name('well-known.domain-check');

Route::middleware(['auth', 'verified', 'organization', 'two-factor', 'onboarded', HandlePrecognitiveRequests::class])->group(function (): void {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Assistant... a member's saved conversations. Sending lives with the other AI writes below.
    Route::get('assistant', [AssistantController::class, 'index'])->name('assistant.index');
    Route::get('assistant/new', [AssistantController::class, 'create'])->name('assistant.create');
    Route::get('assistant/{conversation}', [AssistantController::class, 'show'])
        ->whereUuid('conversation')
        ->name('assistant.show');

    // Onboarding... the gate lives on this group too, and excludes these two
    // routes, so the screen it sends people to is reachable from inside it.
    Route::get('onboarding', [OnboardingController::class, 'show'])
        ->name('onboarding.show');
    Route::post('onboarding/skip', [OnboardingController::class, 'store'])
        ->name('onboarding.skip');

    // Search... the command palette calls this on every keystroke, so it is
    // throttled well above a human typing speed and well below a scraper's.
    Route::get('search', SearchController::class)
        ->middleware('throttle:60,1')
        ->name('search');

    // Notifications... the inbox rides on the shared page props, so these only
    // have to mark rows read and let the next response carry the new count.
    Route::patch('notifications', NotificationBulkController::class)
        ->name('notification.update-all');
    Route::patch('notifications/{notification}', [NotificationController::class, 'update'])
        ->name('notification.update');

    // Announcements... dismissal is per user and stored server-side.
    Route::post('announcements/{announcement}/dismissal', [AnnouncementDismissalController::class, 'store'])
        ->name('announcement.dismiss');

    // Help... the contextual drawer reads one public docs page as JSON.
    Route::get('help/{section}/{page}', [HelpController::class, 'show'])
        ->where(['section' => '[a-z0-9-]+', 'page' => '[a-z0-9-]+'])
        ->name('help.show');

    Route::get('settings/notifications', [UserNotificationPreferenceController::class, 'edit'])
        ->name('user-notification-preference.edit');
    Route::patch('settings/notifications', [UserNotificationPreferenceController::class, 'update'])
        ->name('user-notification-preference.update');
});

// Organization Invitation Acceptance...
Route::get('invitations/{token}', [OrganizationInvitationAcceptanceController::class, 'show'])
    ->name('organization-invitation-acceptance.show');
Route::post('invitations/{token}', [OrganizationInvitationAcceptanceController::class, 'update'])
    ->middleware(['throttle:6,1', 'friction'])
    ->name('organization-invitation-acceptance.update');

Route::middleware(['auth', 'two-factor', HandlePrecognitiveRequests::class])->group(function (): void {
    // Organization...
    Route::get('organizations/create', [OrganizationController::class, 'create'])
        ->name('organization.create');
    Route::post('organizations', [OrganizationController::class, 'store'])
        ->name('organization.store');

    // Domain join... a person with a verified email on a claimed domain joins or asks
    // to join. Outside the organization group: they may have nothing bound yet.
    Route::get('organizations/join', [JoinableOrganizationController::class, 'index'])
        ->name('organization-join.index');
    Route::post('organizations/join', [JoinableOrganizationController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('organization-join.store');
    Route::delete('organizations/join/{accessRequest}', [JoinableOrganizationController::class, 'destroy'])
        ->whereUuid('accessRequest')
        ->name('organization-join.destroy');

    // Archived organizations... listed and restored by their owners, so these sit outside the
    // organization group: the person may have nothing bound at all.
    Route::get('settings/organizations/archived', [ArchivedOrganizationController::class, 'index'])
        ->name('organization-archived.index');
    Route::patch('settings/organizations/archived/{organization}', [ArchivedOrganizationController::class, 'update'])
        ->whereUuid('organization')
        ->name('organization-archived.update');

    Route::middleware('organization')->group(function (): void {
        Route::get('settings/organization', [OrganizationController::class, 'edit'])
            ->name('organization.edit');
        Route::patch('settings/organization', [OrganizationController::class, 'update'])
            ->name('organization.update');
        Route::delete('settings/organization', [OrganizationController::class, 'destroy'])
            ->middleware('password.confirm')
            ->name('organization.destroy');
        Route::post('settings/profile/avatar', [MemberAvatarController::class, 'store'])
            ->middleware('not-impersonating')
            ->name('member-avatar.store');
        Route::delete('settings/profile/avatar', [MemberAvatarController::class, 'destroy'])
            ->middleware('not-impersonating')
            ->name('member-avatar.destroy');
        Route::post('settings/organization/logo', [OrganizationLogoController::class, 'store'])
            ->name('organization-logo.store');
        Route::delete('settings/organization/logo', [OrganizationLogoController::class, 'destroy'])
            ->name('organization-logo.destroy');
        // Network policy... an IP allowlist and an idle timeout for the organization.
        Route::get('settings/security', [OrganizationSecurityController::class, 'edit'])
            ->name('organization-security.edit');
        Route::patch('settings/security', [OrganizationSecurityController::class, 'update'])
            ->name('organization-security.update');
        Route::patch('settings/security/two-factor', [OrganizationTwoFactorPolicyController::class, 'update'])
            ->name('organization-two-factor-policy.update');
        Route::get('settings/organization/ai-usage', [OrganizationAiUsageController::class, 'index'])
            ->name('organization.ai-usage');
        Route::get('settings/organization/api-usage', [OrganizationApiUsageController::class, 'index'])
            ->name('organization.api-usage');

        // Organization data export... owner-only; the download link is signed and
        // short-lived, and the file is looked up inside the organization scope.
        Route::get('settings/organization/exports', [OrganizationExportController::class, 'index'])
            ->name('organization-export.index');
        Route::post('settings/organization/exports', [OrganizationExportController::class, 'store'])
            ->middleware('not-impersonating')
            ->name('organization-export.store');
        Route::get('settings/organization/exports/{export}/download', OrganizationExportDownloadController::class)
            ->middleware('signed')
            ->name('organization-export.download');

        // Domains... a name is claimed, then proven by a TXT record; a foreign id
        // is a 404 because the lookup runs inside the organization scope.
        Route::get('settings/domains', [OrganizationDomainController::class, 'index'])
            ->name('organization-domain.index');
        Route::post('settings/domains', [OrganizationDomainController::class, 'store'])
            ->name('organization-domain.store');
        Route::post('settings/domains/{domain}/verify', OrganizationDomainVerifyController::class)
            ->name('organization-domain.verify');
        Route::patch('settings/domains/{domain}', [OrganizationDomainController::class, 'update'])
            ->name('organization-domain.update');
        Route::delete('settings/domains/{domain}', [OrganizationDomainController::class, 'destroy'])
            ->name('organization-domain.destroy');

        // Billing... the page, then one hop to Stripe's hosted Checkout or the
        // customer portal; the return URL is this page, never request input.
        Route::get('settings/billing', [OrganizationBillingController::class, 'show'])
            ->name('organization-billing.show');
        Route::post('settings/billing/checkout', [OrganizationBillingCheckoutController::class, 'store'])
            ->middleware('not-impersonating')
            ->name('organization-billing.checkout');
        Route::post('settings/billing/credit-packs', [OrganizationBillingCreditPackController::class, 'store'])
            ->middleware('not-impersonating')
            ->name('organization-billing.credit-pack');
        Route::put('settings/billing/auto-top-up', [OrganizationBillingCreditAutoTopUpController::class, 'update'])
            ->middleware('not-impersonating')
            ->name('organization-billing.auto-top-up');
        Route::post('settings/billing/portal', [OrganizationBillingPortalController::class, 'store'])
            ->middleware('not-impersonating')
            ->name('organization-billing.portal');

        // Access requests... approvers decide asks to join by email domain; a
        // foreign id is a 404 because the lookup runs inside the organization scope.
        Route::get('settings/access-requests', [OrganizationAccessRequestController::class, 'index'])
            ->name('organization-access-request.index');
        Route::patch('settings/access-requests/{accessRequest}', [OrganizationAccessRequestController::class, 'update'])
            ->whereUuid('accessRequest')
            ->name('organization-access-request.update');

        // Roles... an organization builds its own; the lookup runs inside the
        // organization, so a foreign id is a 404.
        Route::get('settings/roles', [OrganizationRoleController::class, 'index'])
            ->name('organization-role.index');
        Route::get('settings/roles/create', [OrganizationRoleController::class, 'create'])
            ->name('organization-role.create');
        Route::post('settings/roles', [OrganizationRoleController::class, 'store'])
            ->name('organization-role.store');
        Route::get('settings/roles/{role}/edit', [OrganizationRoleController::class, 'edit'])
            ->whereNumber('role')
            ->name('organization-role.edit');
        Route::patch('settings/roles/{role}', [OrganizationRoleController::class, 'update'])
            ->whereNumber('role')
            ->name('organization-role.update');
        Route::delete('settings/roles/{role}', [OrganizationRoleController::class, 'destroy'])
            ->whereNumber('role')
            ->name('organization-role.destroy');

        // API Tokens...
        Route::get('settings/api-tokens', [OrganizationApiTokenController::class, 'edit'])
            ->name('api-token.edit');
        Route::post('settings/api-tokens', [OrganizationApiTokenController::class, 'store'])
            ->name('api-token.store');
        Route::delete('settings/api-tokens/{token}', [OrganizationApiTokenController::class, 'destroy'])
            ->name('api-token.destroy');

        // Support Access...
        Route::get('settings/support-access', [SupportAccessGrantController::class, 'index'])
            ->name('support-access.index');
        Route::post('settings/support-access', [SupportAccessGrantController::class, 'store'])
            ->name('support-access.store');
        Route::delete('settings/support-access/{grant}', [SupportAccessGrantController::class, 'destroy'])
            ->name('support-access.destroy');

        // Webhooks...
        Route::get('settings/webhooks', [OrganizationWebhookEndpointController::class, 'edit'])
            ->name('webhook.edit');
        Route::post('settings/webhooks', [OrganizationWebhookEndpointController::class, 'store'])
            ->name('webhook.store');
        Route::patch('settings/webhooks/{endpoint}', [OrganizationWebhookEndpointController::class, 'update'])
            ->name('webhook.update');
        Route::delete('settings/webhooks/{endpoint}', [OrganizationWebhookEndpointController::class, 'destroy'])
            ->name('webhook.destroy');
        Route::post('settings/webhooks/deliveries/{delivery}/replay', WebhookDeliveryReplayController::class)
            ->name('webhook.replay');

        // Organization Members...
        Route::get('settings/members', [OrganizationMemberController::class, 'edit'])
            ->name('organization-member.edit');
        Route::post('settings/members/bulk', OrganizationMemberBulkController::class)
            ->name('organization-member.bulk');
        Route::patch('settings/members/{membership}', [OrganizationMemberController::class, 'update'])
            ->name('organization-member.update');
        Route::delete('settings/members/{membership}', [OrganizationMemberController::class, 'destroy'])
            ->name('organization-member.destroy');

        // Membership lifecycle... a member leaves on their own, an owner hands
        // the role on. Both ask for the password again and are closed to an
        // impersonated session.
        Route::post('organization/leave', [OrganizationLeaveController::class, 'store'])
            ->middleware('not-impersonating')
            ->name('organization-leave.store');
        Route::post('organization/ownership-transfer', [OrganizationOwnershipTransferController::class, 'store'])
            ->middleware('not-impersonating')
            ->name('organization-ownership-transfer.store');

        // Imports... the batch routes come first so a batch id is never read as
        // an import key.
        Route::get('settings/imports/batches/{batch}', [ImportController::class, 'show'])
            ->name('import.show');
        Route::post('settings/imports/batches/{batch}/retry', ImportRetryController::class)
            ->name('import.retry');
        Route::get('settings/imports/batches/{batch}/errors', ImportErrorReportController::class)
            ->name('import.errors');
        Route::get('settings/imports/uploads/{upload}', ImportDownloadController::class)
            ->name('import.download');
        Route::get('settings/imports/{import}', [ImportController::class, 'create'])
            ->name('import.create');
        Route::get('settings/imports/{import}/template', ImportTemplateController::class)
            ->name('import.template');
        Route::post('settings/imports/{import}', [ImportController::class, 'store'])
            ->name('import.store');

        // Organization Invitations...
        Route::get('settings/invitations', [OrganizationInvitationController::class, 'index'])
            ->name('organization-invitation.index');
        Route::get('settings/members/invite', [OrganizationInvitationController::class, 'create'])
            ->name('organization-invitation.create');
        Route::post('settings/members/invite', [OrganizationInvitationController::class, 'store'])
            ->name('organization-invitation.store');
        Route::delete('settings/invitations/{invitation}', [OrganizationInvitationController::class, 'destroy'])
            ->name('organization-invitation.destroy');

        // Audit Log...
        Route::get('settings/audit', [AuditLogController::class, 'index'])
            ->name('audit-log.index');

        // Saved Searches...
        Route::post('settings/saved-searches', [SavedSearchController::class, 'store'])
            ->name('saved-search.store');
        Route::get('settings/saved-searches/{search}', [SavedSearchController::class, 'show'])
            ->name('saved-search.show');
        Route::patch('settings/saved-searches/{search}', [SavedSearchController::class, 'update'])
            ->name('saved-search.update');
        Route::delete('settings/saved-searches/{search}', [SavedSearchController::class, 'destroy'])
            ->name('saved-search.destroy');

        // Organization Switch...
        Route::put('organization-switch', [OrganizationSwitchController::class, 'update'])
            ->name('organization-switch.update');
    });

    // User...
    Route::delete('user', [UserController::class, 'destroy'])
        ->middleware(['verified', 'not-impersonating'])
        ->name('user.destroy');

    // User Profile...
    Route::redirect('settings', '/settings/profile');
    Route::get('settings/profile', [UserProfileController::class, 'edit'])->name('user-profile.edit');
    Route::patch('settings/profile', [UserProfileController::class, 'update'])
        ->middleware('not-impersonating')
        ->name('user-profile.update');
    Route::post('settings/phone/code', [PhoneCodeController::class, 'store'])
        ->middleware(['verified', 'not-impersonating'])
        ->name('phone-code.store');
    Route::post('settings/phone/verification', [PhoneVerificationController::class, 'store'])
        ->middleware(['verified', 'not-impersonating'])
        ->name('phone-verification.store');

    // Personal-data export... the download link arrives signed and expiring
    // through a notification; the file lives under the requester's own id, so
    // a foreign file name is a 404.
    Route::post('settings/profile/gdpr-export', [GdprController::class, 'store'])
        ->middleware('not-impersonating')
        ->name('gdpr-export.store');
    Route::get('settings/profile/gdpr-export/{file}', [GdprController::class, 'show'])
        ->middleware('signed')
        ->name('gdpr-export.download');

    // User Password...
    Route::get('settings/password', [UserPasswordController::class, 'edit'])
        ->middleware(['verified', 'not-impersonating'])
        ->name('password.edit');
    Route::put('settings/password', [UserPasswordController::class, 'update'])
        ->middleware(['verified', 'throttle:6,1', 'not-impersonating'])
        ->name('password.update');

    // Appearance...
    Route::get('settings/appearance', fn () => Inertia::render('appearance/update'))->name('appearance.edit');

    // Locale... an explicit choice is a write, so it is a PUT rather than a
    // link, and it is remembered on the person rather than in this tab.
    Route::put('settings/locale', UserLocaleController::class)
        ->name('user-locale.update');

    // User Two-Factor Authentication...
    Route::get('settings/two-factor', [UserTwoFactorAuthenticationController::class, 'show'])
        ->middleware(['verified', 'not-impersonating'])
        ->name('two-factor.show');

    // Browser Sessions...
    Route::get('settings/sessions', [BrowserSessionController::class, 'show'])
        ->name('browser-session.show');
    Route::delete('settings/sessions', [BrowserSessionController::class, 'destroy'])
        ->middleware('not-impersonating')
        ->name('browser-session.destroy');

    // User Passkeys...
    Route::get('settings/passkeys', [UserPasskeyController::class, 'show'])
        ->middleware(['verified', 'not-impersonating'])
        ->name('passkey.show');

    // User Impersonation...
    Route::delete('impersonation', [UserImpersonationController::class, 'destroy'])
        ->name('user-impersonation.destroy');

    // AI, throttled per user so a loop in the browser cannot burn the quota in seconds...
    Route::middleware('throttle:30,1')->group(function (): void {
        Route::post('ai/confirm/{token}', [AiConfirmController::class, 'store'])
            ->name('ai-confirm.store');

        Route::middleware('organization')->group(function (): void {
            Route::post('ai/blocks', [AiBlockController::class, 'store'])
                ->name('ai-block.store');
            Route::get('ai/proposals', [AiProposalController::class, 'index'])
                ->name('ai-proposal.index');
            Route::get('ai/proposals/{proposal}', [AiProposalController::class, 'show'])
                ->name('ai-proposal.show');
            Route::post('ai/proposals', [AiProposalController::class, 'store'])
                ->name('ai-proposal.store');
            Route::post('ai/draft', [AiDraftController::class, 'store'])
                ->name('ai-draft.store');
            Route::post('ai/assistant', [AssistantController::class, 'store'])
                ->name('assistant.store');
        });
    });
});

Route::middleware(['guest', HandlePrecognitiveRequests::class])->group(function (): void {
    // User...
    Route::get('register', [UserController::class, 'create'])
        ->name('register');
    Route::post('register', [UserController::class, 'store'])
        ->middleware('friction')
        ->name('register.store');

    // Waitlist...
    Route::get('waitlist', [WaitlistController::class, 'create'])
        ->name('waitlist.create');
    Route::post('waitlist', [WaitlistController::class, 'store'])
        ->middleware(['throttle:6,1', 'friction'])
        ->name('waitlist.store');

    // User Password...
    Route::get('reset-password/{token}', [UserPasswordController::class, 'create'])
        ->name('password.reset');
    Route::post('reset-password', [UserPasswordController::class, 'store'])
        ->name('password.store');

    // User Email Reset Notification...
    Route::get('forgot-password', [UserEmailResetNotificationController::class, 'create'])
        ->name('password.request');
    Route::post('forgot-password', [UserEmailResetNotificationController::class, 'store'])
        ->name('password.email');

    // User Magic Link...
    Route::get('magic-link', [UserMagicLinkController::class, 'create'])
        ->name('magic-link.create');
    Route::post('magic-link', [UserMagicLinkController::class, 'store'])
        ->middleware(['throttle:6,1', 'friction'])
        ->name('magic-link.store');
    Route::get('magic-link/{token}', [UserMagicLinkController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('magic-link.update');

    // Social Authentication...
    Route::get('auth/{provider}/redirect', [SocialAuthController::class, 'show'])
        ->name('social-auth.show');
    Route::get('auth/{provider}/callback', [SocialAuthController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('social-auth.update');

    // Session...
    Route::get('login', [SessionController::class, 'create'])
        ->name('login');
    Route::post('login', [SessionController::class, 'store'])
        ->name('login.store');
});

// Admin control plane... cross-organization by design, so the organization
// middleware stays off and every query inside reads without the tenant scope.
// The gate denies with a 404: to anyone without the platform ability, these
// routes do not exist.
Route::middleware(['auth', 'two-factor', EnsurePlatformAdmin::class])->group(function (): void {
    Route::post('users/{user}/impersonation', [UserImpersonationController::class, 'store'])
        ->name('user-impersonation.store');
    Route::get('admin', AdminHealthController::class)
        ->name('admin.index');
    Route::get('admin/settings', [AdminPlatformSettingController::class, 'edit'])
        ->name('admin.settings.edit');
    Route::patch('admin/settings', [AdminPlatformSettingController::class, 'update'])
        ->middleware(HandlePrecognitiveRequests::class)
        ->name('admin.settings.update');
    Route::get('admin/waitlist', [AdminWaitlistController::class, 'index'])
        ->name('admin.waitlist.index');
    Route::patch('admin/waitlist/{waitlistEntry}', [AdminWaitlistController::class, 'update'])
        ->middleware(HandlePrecognitiveRequests::class)
        ->name('admin.waitlist.update');
    Route::get('admin/revenue', AdminRevenueController::class)
        ->name('admin.revenue');
    Route::get('admin/revenue/pdf', AdminRevenuePdfController::class)
        ->name('admin.revenue-pdf');
    Route::get('admin/{page}', [AdminResourceController::class, 'index'])
        ->name('admin.pages');
    Route::patch('admin/users/{user}', [AdminUserController::class, 'update'])
        ->whereUuid('user')
        ->middleware(['not-impersonating', HandlePrecognitiveRequests::class])
        ->name('admin.users.update');

    // Announcements... the list is an admin page; these are its write screens.
    Route::get('admin/announcements/create', [AdminAnnouncementController::class, 'create'])
        ->name('admin.announcements.create');
    Route::post('admin/announcements', [AdminAnnouncementController::class, 'store'])
        ->middleware(HandlePrecognitiveRequests::class)
        ->name('admin.announcements.store');
    Route::get('admin/announcements/{announcement}/edit', [AdminAnnouncementController::class, 'edit'])
        ->name('admin.announcements.edit');
    Route::patch('admin/announcements/{announcement}', [AdminAnnouncementController::class, 'update'])
        ->middleware(HandlePrecognitiveRequests::class)
        ->name('admin.announcements.update');
    Route::delete('admin/announcements/{announcement}', [AdminAnnouncementController::class, 'destroy'])
        ->name('admin.announcements.destroy');

    // AI credit... a platform grant to one organization, written to the ledger and the audit log.
    Route::get('admin/ai-credits/create', [AdminAiCreditController::class, 'create'])
        ->name('admin.ai-credits.create');
    Route::post('admin/ai-credits', [AdminAiCreditController::class, 'store'])
        ->middleware(HandlePrecognitiveRequests::class)
        ->name('admin.ai-credits.store');
});

Route::middleware(['auth', HandlePrecognitiveRequests::class])->group(function (): void {
    // User Email Verification...
    Route::get('verify-email', [UserEmailVerificationNotificationController::class, 'create'])
        ->name('verification.notice');
    Route::post('email/verification-notification', [UserEmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    // User Email Verification...
    Route::get('verify-email/{id}/{hash}', [UserEmailVerificationController::class, 'update'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    // Session...
    Route::post('logout', [SessionController::class, 'destroy'])
        ->name('logout');
});

// Value gallery... every value component with a value and with nothing. It is a
// reference page and the browser test's subject, never part of production.
if (! app()->environment('production')) {
    Route::get('_value-gallery', fn () => Inertia::render('value-gallery', [
        'now' => now()->toIso8601String(),
    ]))->name('value-gallery');

    // Block gallery... every AI block the renderer knows, plus one it does not,
    // on one page. It is the reference for what each block looks like and what
    // the browser tests read.
    Route::get('_block-gallery', fn () => Inertia::render('block-gallery', [
        'blocks' => [
            ...BlockCollection::fromPayloads([
                ['type' => 'text', 'text' => 'A sentence the agent wrote.'],
                ['type' => 'markdown', 'markdown' => "## Heading\n\nA [link](https://example.com) and `code`.<script>alert(1)</script>"],
                ['type' => 'table', 'columns' => ['Member', 'Role'], 'rows' => [['Taylor', 'Owner'], ['Jess', 'Admin']]],
                ['type' => 'list', 'ordered' => false, 'items' => ['First', 'Second', 'Third']],
                ['type' => 'metric', 'label' => 'Active members', 'value' => '128', 'delta' => '+12', 'trend' => 'up'],
                ['type' => 'form', 'action' => 'invite-member', 'values' => ['email' => 'new@example.com', 'role' => 'member']],
            ])->toArray(),
            ['type' => 'quantum-hologram', 'text' => 'A block from the future.'],
        ],
    ]))->name('block-gallery');
}
