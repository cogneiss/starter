export type AccessRequest = {
id: string,
name: string,
email: string,
status: AccessRequestStatus,
createdAt: string,
decidedAt: string | null,
};
export type AccessRequestStatus = 'pending' | 'approved' | 'rejected' | 'withdrawn';
export type Activity = {
id: string,
description: string,
event: string | null,
subject_type: string | null,
subject_id: string | null,
causer: string | null,
created_at: string,
};
export type ActivityRisk = 'watch' | 'suspicious';
export type AdminRow = {
id: string,
cells: Record<string, string>,
};
export type AiAuditStatus = 'ok' | 'blocked' | 'error';
export type AiAutoTopUpStatus = 'pending' | 'succeeded' | 'failed';
export type AiAutoTopUpStop = 'payment_refused' | 'card_missing' | 'pack_unavailable' | 'unconfirmed' | 'no_longer_due' | 'consent_missing' | 'subscription_inactive' | 'threshold_above_credit';
export type AiBlockType = 'text' | 'markdown' | 'table' | 'list' | 'metric' | 'form' | 'confirm';
export type AiConfirmBlock = {
type: AiBlockType,
summary: string,
expires_at: string,
token: string,
};
export type AiConfirmToken = {
id: string,
action: string,
summary: string,
expires_at: string,
status: AiProposalStatus,
created_at: string,
proposed_by: string | null,
run_id: string | null,
can_confirm: boolean,
};
export type AiFormBlock = {
type: AiBlockType,
summary: string,
fields: AiFormField[],
action: string,
};
export type AiFormField = {
name: string,
value: string,
};
export type AiListBlock = {
type: AiBlockType,
items: string[],
ordered: boolean,
};
export type AiMarkdownBlock = {
type: AiBlockType,
html: string,
markdown: string,
};
export type AiMetricBlock = {
type: AiBlockType,
label: string,
value: string,
delta: string | null,
trend: AiMetricTrend | null,
};
export type AiMetricTrend = 'up' | 'down' | 'flat';
export type AiProposalRunEntry = {
id: string,
agent: string,
status: AiAuditStatus,
tool_calls: string[],
created_at: string,
};
export type AiProposalStatus = 'pending' | 'confirmed' | 'expired';
export type AiReservationStatus = 'held' | 'settled' | 'released';
export type AiTableBlock = {
type: AiBlockType,
columns: string[],
rows: string[][],
};
export type AiTextBlock = {
type: AiBlockType,
text: string,
};
export type AiUsage = {
since: string,
runs: number,
tokens: number,
cost_micros: number,
blocked: number,
agents: AiUsageRow[],
tiers: AiUsageRow[],
};
export type AiUsageRow = {
name: string,
runs: number,
tokens: number,
cost_micros: number,
};
export type AnnouncementBanner = {
id: string,
title: string,
body_html: string,
level: AnnouncementLevel,
};
export type AnnouncementLevel = 'info' | 'warning';
export type ApiToken = {
id: string,
name: string,
abilities: string[],
lastUsedAt: string | null,
expiresAt: string | null,
createdAt: string,
allowedIpCount: number,
};
export type ApiTokenRisk = {
tokenName: string,
organizationName: string,
rating: ActivityRisk,
reasons: string[],
};
export type ApiUsage = {
since: string,
requests: number,
throttled: number,
tier: string,
limit: number,
remaining: number,
daily: ApiUsageRow[],
endpoints: ApiUsageRow[],
tokens: ApiUsageRow[],
};
export type ApiUsageRow = {
name: string,
requests: number,
};
export type AppNotification = {
id: string,
title: string,
url: string | null,
created_at: string,
};
export type ArchivedOrganization = {
id: string,
name: string,
archived_at: string,
restorable_until: string,
};
export type AutoTopUpCharge = 'paid' | 'refused' | 'processing';
export type BillingAutoTopUp = {
enabled: boolean,
pack: string,
thresholdMicros: number,
monthlyLimit: number,
usedThisMonth: number,
stoppedReason: string | null,
thresholds: number[],
maxPerMonth: number,
};
export type BillingCreditPack = {
key: string,
name: string,
creditMicros: number,
};
export type BillingPlan = {
key: string,
name: string,
includedSeats: number,
maxSeats: number | null,
intervals: string[],
trialDays: number | null,
trialEligible: boolean,
meteredIntervals: string[],
};
export type BillingPricingPlan = {
key: string,
name: string,
intervals: string[],
monthlyAmountMicros: number | null,
yearlyAmountMicros: number | null,
maxSeats: number | null,
trialDays: number | null,
features: string[],
meteredIntervals: string[],
};
export type BillingRevenue = {
currency: string,
mrrMicros: number,
payingSubscriptions: number,
trialingSubscriptions: number,
unpricedSubscriptions: number,
customerChurnRate: number | null,
revenueChurnRate: number | null,
};
export type BillingRevenuePoint = {
label: string,
mrrMicros: number,
newMicros: number,
expansionMicros: number,
contractionMicros: number,
churnedMicros: number,
};
export type BillingStanding = 'good' | 'grace' | 'restricted';
export type BillingStandingShared = {
enabled: boolean,
standing: BillingStanding,
};
export type BillingSummary = {
plan: string,
planName: string,
status: string | null,
seatsUsed: number,
seatsIncluded: number,
seatsMax: number | null,
endsAt: string | null,
cardBrand: string | null,
cardLastFour: string | null,
onGracePeriod: boolean,
pastDue: boolean,
subscribed: boolean,
hasOpenSubscription: boolean,
creditBalanceMicros: number,
metered: boolean,
onTrial: boolean,
trialEndsAt: string | null,
};
export type BrowserSession = {
id: string,
device: string,
ip_address: string | null,
last_active_diff: string,
current: boolean,
};
export type BulkMembershipAction = 'suspend' | 'reactivate' | 'remove';
export type CookieConsent = {
required: boolean,
choice: CookieConsentChoice | null,
};
export type CookieConsentChoice = 'granted' | 'denied';
export type DomainJoinMode = 'auto' | 'request';
export type DomainPurpose = 'email' | 'host';
export type ExportFormat = 'csv' | 'xlsx';
export type FilterType = 'select' | 'multi-select' | 'boolean' | 'range' | 'date-range';
export type HealthStatus = 'ok' | 'degraded' | 'failed';
export type HelpTopic = {
section: string,
page: string,
};
export type HostKind = 'apex' | 'organization_subdomain' | 'custom_domain' | 'unknown';
export type Impersonator = {
id: string,
name: string | null,
};
export type InviteMember = {
email: string,
role: string,
};
export type JoinableOrganization = {
domainId: string,
name: string,
logoUrl: string | null,
joinMode: DomainJoinMode,
pendingRequestId: string | null,
};
export type KnownFeatures = 'ai-assist-enabled' | 'ai-briefing-enabled' | 'custom-domains' | 'custom-roles' | 'domain-join' | 'impersonation-enabled' | 'media-library' | 'social-login-enabled' | 'write-api';
export type LegalDocument = 'terms' | 'privacy';
export type LegalPage = {
title: string,
description: string,
version: string,
html: string,
};
export type LoginHistoryEntry = {
id: string,
device: string,
ip_address: string | null,
successful: boolean,
created_at_diff: string,
};
export type MembershipStatus = 'active' | 'suspended';
export type Organization = {
id: string,
name: string,
slug: string,
personal: boolean,
require_two_factor: boolean,
logo_url: string | null,
billing_enabled: boolean,
};
export type OrganizationDomain = {
id: string,
domain: string,
purpose: DomainPurpose,
verified: boolean,
verifiedAt: string | null,
lastCheckedAt: string | null,
recordName: string,
recordValue: string,
cnameTarget: string | null,
joinMode: DomainJoinMode | null,
joinRole: string | null,
createdAt: string,
};
export type OrganizationExport = {
id: string,
status: OrganizationExportStatus,
sizeBytes: number | null,
checksumSha256: string | null,
failureReason: string | null,
requestedBy: string | null,
createdAt: string,
completedAt: string | null,
expiresAt: string | null,
downloadUrl: string | null,
};
export type OrganizationExportStatus = 'pending' | 'building' | 'ready' | 'failed' | 'expired';
export type OrganizationInvitation = {
id: string,
email: string,
role: string,
expires_at: string,
invited_by: undefined | string | null,
};
export type OrganizationIpRange = {
cidr: string,
label: string | null,
};
export type OrganizationMember = {
id: string,
name: string,
email: string,
status: MembershipStatus,
role: string | null,
avatar_url: string | null,
};
export type OrganizationRole = {
id: number,
name: string,
protected: boolean,
editable: boolean,
permissions: string[],
memberCount: number,
};
export type OrganizationSecurity = {
allowed_ip_ranges: OrganizationIpRange[],
idle_timeout_minutes: number | null,
current_ip: string | null,
idle_timeout_min: number,
idle_timeout_max: number,
session_lifetime_minutes: number,
two_factor_roles: TwoFactorRole[],
two_factor_grace_days: number,
two_factor_required_for_all: boolean,
};
export type Passkey = {
id: number,
name: string,
authenticator: string | null,
created_at_diff: string | null,
last_used_at_diff: string | null,
};
export type PermissionGroup = {
group: string,
permissions: PermissionOption[],
};
export type PermissionOption = {
name: string,
label: string,
description: string,
grantable: boolean,
};
export type PhoneVerification = {
verified: boolean,
code_pending: boolean,
};
export type PlatformSettingKey = 'signup_mode' | 'ai_kill_switch' | 'allowed_email_senders';
export type PlatformSettings = {
signup_mode: SignupMode,
ai_kill_switch: boolean,
allowed_email_senders: string,
};
export type RecordPeek = {
id: string,
title: string,
fields: Record<string, string>,
};
export type RenderedDocPage = {
section: string,
slug: string,
title: string,
description: string,
html: string,
sourceUrl: string,
};
export type ResourceFilter = {
key: string,
label: string,
type: FilterType,
options: ResourceFilterOption[],
value: string | boolean | Record<string, string | number> | Array<string> | null,
};
export type ResourceFilterOption = {
value: string,
label: string,
count: number,
};
export type ResourceList = {
rows: Array<unknown>,
total: number,
pages: number,
query: ResourceQuery,
filters: ResourceFilter[],
searches: SavedSearch[],
};
export type ResourceQuery = {
q: string,
sort: string | null,
dir: 'asc' | 'desc',
page: number,
per: number,
filters: Record<string, string | boolean | Record<string, string | number> | Array<string>>,
includes: string[],
};
export type SavedSearch = {
id: string,
name: string,
isDefault: boolean,
query: ResourceQuery,
};
export type SearchGroup = {
key: string,
label: string,
results: SearchResult[],
};
export type SearchResult = {
label: string,
description: string | null,
url: string,
};
export type SeatUsage = {
used: number,
limit: number,
};
export type SignupMode = 'open' | 'invite_only' | 'waitlist';
export type SupportAccessGrant = {
id: string,
note: string | null,
grantedByName: string | null,
expiresAt: string,
revokedAt: string | null,
active: boolean,
createdAt: string,
uses: SupportAccessUse[],
};
export type SupportAccessUse = {
staffName: string,
startedAt: string,
endedAt: string | null,
};
export type TwoFactorRole = {
id: number,
name: string,
required: boolean,
};
export type User = {
id: string,
name: string,
email: string,
email_verified_at: string | null,
two_factor_enabled: boolean,
is_super_admin: boolean,
created_at: string,
updated_at: string,
};
export type WaitlistEntry = {
id: string,
email: string,
name: string | null,
status: WaitlistStatus,
created_at: string,
};
export type WaitlistStatus = 'pending' | 'approved' | 'rejected';
export type WebhookDelivery = {
id: string,
endpointId: string,
event: string,
attempt: number,
status: string,
statusCode: number | null,
durationMs: number | null,
nextAttemptAt: string | null,
createdAt: string,
};
export type WebhookEndpoint = {
id: string,
url: string,
description: string | null,
events: string[],
active: boolean,
consecutiveFailures: number,
createdAt: string,
};
