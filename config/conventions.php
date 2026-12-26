<?php

declare(strict_types=1);

use App\Models\AiAuditLog;
use App\Models\AiAutoTopUp;
use App\Models\AiAutoTopUpSetting;
use App\Models\AiCreditLedgerEntry;
use App\Models\AiCreditReservation;
use App\Models\AiDocument;
use App\Models\AiMemory;
use App\Models\Announcement;
use App\Models\ApiIdempotencyKey;
use App\Models\ApiRequestLog;
use App\Models\ApiToken;
use App\Models\AuditChain;
use App\Models\FeatureOverride;
use App\Models\ImpersonationLog;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\LegalAcceptance;
use App\Models\LoginHistory;
use App\Models\Media;
use App\Models\OnboardingProgress;
use App\Models\OrganizationAccessRequest;
use App\Models\OrganizationDomain;
use App\Models\OrganizationExport;
use App\Models\PlatformSetting;
use App\Models\RevenueSnapshot;
use App\Models\Role;
use App\Models\RoleTemplate;
use App\Models\SavedSearch;
use App\Models\SocialAccount;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\SupportAccessGrant;
use App\Models\TempUpload;
use App\Models\UsageReport;
use App\Models\WaitlistEntry;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;

return [
    /** Models with no factory — pivots and framework-owned tables. */
    'models_without_factory' => [
        Role::class => 'Spatie permission role, written by RoleTemplateSeeder rather than by a factory.',
    ],

    /** Models with no resource adapter, with a reason. G5 fails on anything absent from here. */
    'non_resource_models' => [
        AiAuditLog::class => 'Append-only AI usage log, reported in aggregate by ai:usage, never linked.',
        AiAutoTopUp::class => 'One attempt to buy a credit pack by itself, never deleted by the app and never listed or linked as a record.',
        AiAutoTopUpSetting::class => "An organization's choice to top up its AI credit by itself, managed on the billing settings page, never listed or linked as a record.",
        AiCreditLedgerEntry::class => 'Append-only AI credit ledger, summed for a balance, never listed as a record.',
        AiCreditReservation::class => "A run's held budget estimate, summed by AiQuota and settled by the run, never listed or linked as a record.",
        AiDocument::class => 'Retrieval corpus rows, reached only through an agent tool, never listed or linked.',
        AiMemory::class => "One person's private assistant memory, written by one tool and read into their own prompt, never listed or linked.",
        Announcement::class => 'A platform banner written on one admin form and shown in the app shell, never listed or linked as a record.',
        ApiIdempotencyKey::class => 'The stored outcome of one retried API write, replayed by EnforceIdempotencyKey, never listed or linked.',
        ApiRequestLog::class => 'Append-only API usage log, reported in aggregate on the usage page, never listed or linked.',
        ApiToken::class => 'A credential, not a record: shown only on its own settings page, never listed or linked as data.',
        AuditChain::class => 'The head and prune anchor of one audit hash chain, read by audit:verify, never listed or linked.',
        FeatureOverride::class => 'pending resource adapter',
        PlatformSetting::class => 'A platform-wide setting read by key through PlatformSettings, edited on one admin form, never listed or linked as a record.',
        WaitlistEntry::class => 'A platform-wide waiting-list row decided on one admin page, never listed as a resource or linked as data.',
        ImpersonationLog::class => 'Append-only audit table, never listed or linked.',
        ImportBatch::class => 'One run of an import, shown by its own progress page, never listed as a record.',
        ImportRow::class => 'A single line of an uploaded file, reached only through its batch.',
        LegalAcceptance::class => 'Append-only record of who accepted which version of a legal document, read through the personal-data export, never listed or linked.',
        LoginHistory::class => 'Append-only audit table, read through UserData, never linked.',
        Media::class => 'A file attached to a record, reached through the model it belongs to, never listed or linked as a record of its own.',
        OnboardingProgress::class => "One person's decision to skip the activation checklist, read by the gate, never listed as a record.",
        OrganizationAccessRequest::class => 'One ask to join an organization by email domain, decided on the access requests settings page, never listed as a record.',
        OrganizationDomain::class => 'A name an organization claims and proves by TXT record, managed on its own settings page, never listed as a record.',
        OrganizationExport::class => 'One request for a zip of the organization data, shown on its own settings page, never listed as a record.',
        Role::class => 'pending resource adapter',
        RoleTemplate::class => 'Seed data for new organizations, not a user-facing record.',
        SavedSearch::class => "One person's kept views of a list, offered by the list itself, never listed as records of their own.",
        SocialAccount::class => 'Provider link shown on the profile page, never listed on its own.',
        RevenueSnapshot::class => 'One day of platform revenue with no organization, written by billing:snapshot-revenue and charted on one admin page, never listed or linked as a record.',
        Subscription::class => "An organization's Stripe subscription, managed on the billing settings page, never listed or linked as a record.",
        SubscriptionItem::class => 'One price line of a subscription, with no organization column, reached only through its subscription.',
        SupportAccessGrant::class => "An organization's time-limited permission for platform staff, managed on its own settings page, never listed or linked as data.",
        TempUpload::class => 'A file waiting for a scanner, replaced by whatever it becomes, never listed as a record.',
        UsageReport::class => 'One frozen window of metered usage sent to Stripe by billing:report-usage, never listed or linked as a record.',
        WebhookDelivery::class => 'One send attempt, shown on the webhooks settings page, never listed as a record of its own.',
        WebhookEndpoint::class => 'A delivery target with a signing secret, managed on its own settings page, never listed or linked as data.',
    ],

    /** Frontend paths allowed to carry a hex colour or a hard-coded duration, with a reason. A directory exempts everything under it. */
    'ux_token_exemptions' => [
        'resources/js/lib/motion.ts' => 'The module that defines the named durations the rest of the interface reads.',
        'resources/js/components/ui' => 'Vendored shadcn primitives, regenerated from upstream rather than edited by hand.',
    ],
];
