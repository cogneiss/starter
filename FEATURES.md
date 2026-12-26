# Features

What ships in this starter kit, split into what your users touch and what you
touch. Setup instructions live in [README.md](README.md).

## User-facing

### Authentication

| Feature               | Details                                                                                                                                                                                                    |
| --------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Registration          | Name, email, password. Sends a verification email and logs the user in.                                                                                                                                    |
| Disposable email blocking | Refuses throwaway inboxes (`config/email_blocking.php`, `EMAIL_BLOCKING_ENABLED`) on registration, waitlist, invitations and an address change; a platform admin unblocks a domain or address in the platform settings. |
| Password login        | Email and password, with "remember me" and rate limiting.                                                                                                                                                  |
| Social login          | Google, GitHub and Microsoft (Entra ID) through Socialite. Off by default; an OAuth email that matches an existing verified account links to it instead of creating a second one, and an unverified match is refused. A Microsoft identity is keyed on tenant and object id, and its email counts only when the ID token's `xms_edov` claim is true. |
| Magic link            | Request a one-time login link by email. Tokens last 15 minutes, work once, and never reveal whether an address is registered.                                                                              |
| Passkeys              | Register and sign in with WebAuthn (Touch ID, Face ID, Windows Hello, hardware keys) via Fortify. Passwordless, and throttled to 10 attempts a minute.                                                     |
| Two-factor auth       | TOTP with a QR code, confirmation step, and single-use recovery codes. Enabling it requires a password confirmation.                                                                                       |
| Password reset        | Emailed reset link with the usual token expiry and throttling.                                                                                                                                             |
| Email verification    | Signed verification links, resend endpoint, and a `verified` guard on the dashboard.                                                                                                                       |
| Password confirmation | Re-prompts for the password before sensitive settings changes.                                                                                                                                             |

Every path respects two-factor: magic links and passkeys hand a 2FA user to the
challenge screen instead of logging them straight in. An organization can also
require two-factor for everyone in it — members without it are held on the setup
screen until they enable it.

Behind these screens: registering (`register`, `register.store`) runs
`CreateUser`, which also creates the personal organization. Password sign-in is
`login.store` and `logout`. A forgotten password goes through `password.request`
and `password.email` (`CreateUserEmailResetNotification` sends the link), then
`password.reset` and `password.store` (`CreateUserPassword` saves the new one).
Changing it from settings uses `password.edit` and `password.update`, which call
`UpdateUserPassword`. Email verification uses `verification.notice`,
`verification.send` and `verification.verify`, and
`CreateUserEmailVerificationNotification` sends the message. A magic link is
requested on `magic-link.create`, mailed by `magic-link.store` through
`CreateUserMagicLinkNotification`, and spent on `magic-link.update`, where
`CreateSessionFromMagicLink` takes the token out of the cache so it works once.
Passkeys are managed on `passkey.show`; `well-known.passkeys` serves
`/.well-known/passkey-endpoints`, which lets a password manager find the enrol
and manage pages. Social login starts at `social-auth.show` and returns to
`social-auth.update`; `EnabledSocialProviders` lists only the providers that
have credentials in the environment and `LinkSocialAccount` finds or creates the
user behind an OAuth identity. Two-factor setup is `two-factor.show`.

Passwords are checked against the Have I Been Pwned range API at registration, reset and password change, and a breached one is refused with a validation error. Only the first five characters of the password's SHA-1 hash leave the server, and an unreachable API lets the password through. `config/security.php` holds the switch (`PASSWORD_UNCOMPROMISED`, on by default) and the allowed breach count.
The signup mode set on the platform settings page decides who may create an
account, and `app/Actions/AssertRegistrationAllowed.php` enforces it inside
`app/Actions/CreateUser.php`, so the register form and a first social sign-in
follow one rule. Open lets anyone in. Invite only admits an address that
registers with the token from its invitation mail: the invitation page links a
person without an account to the register form with the token, the invitation
is accepted on registration, and a typed address alone is refused. A social
sign-in carries no token, so it is admitted only when the provider vouches for
an address with a pending invitation. Waitlist admits an address an admin approved, and a refusal
is a 403 page that never says whether the address is invited or on the list.
People join the list on the public waitlist page (`waitlist.create` and
`waitlist.store`, `app/Actions/JoinWaitlist.php`), which answers the same way
for every address and sits behind the form friction checks and a throttle.
Platform admins approve or reject entries on the admin waitlist page
(`admin.waitlist.index` and `admin.waitlist.update`,
`app/Actions/DecideWaitlistEntry.php`); an approval mails a signed, expiring
link to the register form with the address filled in, and each decision is
audited. The entry is deleted when the person registers. Waitlist mode never
admits on an invitation: a person with only a pending invitation is refused
there, by design.

Every account `CreateUser` makes gets one `legal_acceptances` row per document
(terms and privacy), written by `RecordLegalAcceptance` in the same transaction
with the version the file holds at that moment, never one the request sends. The
register form needs the terms box ticked; a first social sign-in has no form, so
the login page says that continuing accepts both. Existing accounts are not
asked again.

### Account settings

- **Profile** — update name and email; changing the email drops verification and
  requires re-verifying.
- **Password** — update with current-password confirmation, throttled.
- **Passkeys** — list, name, and delete registered credentials.
- **Two-factor** — enable, confirm, view and regenerate recovery codes, disable.
- **Appearance** — light, dark, or follow the system, persisted in a cookie so
  the server renders the right theme on first paint (no flash).
- **Browser sessions** — see every browser signed in to the account, with device
  and last activity, and log the others out with one password-confirmed click.
- **Login history** — the last ten sign-in attempts, successful and failed, kept
  for 90 days and then pruned.
- **Delete account** — password-confirmed, permanent.
- **Phone number** — store a validated number (kept as E.164) on the profile and,
  where the platform turns it on, confirm it with a texted code. Only a log driver
  ships, so no real text is sent (`config/phone.php`, `NormalizePhone`,
  `SendPhoneCode`, `VerifyPhone`, `phone-code.store`, `phone-verification.store`).
- **Language** — pick one of the supported locales (`en` and `nl` ship); the
  choice is stored on the user.
- **Personal data export** — request a download of everything held about you,
  queued and delivered as a file.

Behind these screens: the profile form is `user-profile.edit` and
`user-profile.update` (`UpdateUser` clears email verification when the address
changes), and account deletion is `user.destroy`, which runs `DeleteUser`.
Theme is `appearance.edit`. Browser sessions are listed on `browser-session.show`
and signed out on `browser-session.destroy`, which calls
`DeleteOtherBrowserSessions`. The language choice is saved by
`user-locale.update`. Per-channel notification settings are
`user-notification-preference.edit` and `user-notification-preference.update`.
The personal data export is requested on `gdpr-export.store` and fetched from
`gdpr-export.download`. API tokens are managed on `api-token.edit`,
`api-token.store` and `api-token.destroy`.

### Organizations

Every user belongs to at least one organization, and everything they create
lives inside it.

- **Switcher** — users in more than one organization switch from the sidebar;
  the switcher stays hidden for anyone in a single organization, so a solo
  sign-up never sees it. Signing up on your own creates a personal organization
  behind the scenes, which is why the kit suits B2C products as well as B2B.
- **Members** — a list of everyone in the organization with their role and
  status, plus removal.
- **Invitations** — invite by email, resend, revoke. Accepting an invitation
  joins the organization; the last active owner cannot be removed or demoted.
- **Roles** — owner, admin and member ship as templates, cloned into each new
  organization. An organization builds its own on top of those, and a role can
  carry only permissions its editor holds.
- **Suspension** — suspend a member without deleting anything, then reactivate
  them later. A suspended member keeps their data and loses their access.
- **Organization settings** — name, and a switch that requires two-factor
  authentication from every member.
- **Join by email domain** — an organization that verified an email domain can
  let people with a verified address on it join straight away or ask for access.
  `DiscoverJoinableOrganizations` decides who sees which organization, and
  `ResolveDomainJoinRole` picks the role they get.
  `organization-join.index` lists the organizations open to the signed-in person,
  `organization-join.store` runs `JoinOrganizationByDomain` (auto) or
  `RequestOrganizationAccess` (request), and `organization-join.destroy` runs
  `WithdrawAccessRequest`. Approvers with `members.invite` decide on
  `organization-access-request.index` and `organization-access-request.update`
  (`DecideAccessRequest`). A domain manager sets the mode and role through
  `organization-domain.update` (`UpdateOrganizationDomainJoin`); the default role
  is `config/organizations.php`. Joining always goes through
  `AddOrganizationMember`, so seat limits apply, and a verified domain never lets
  anyone register in `invite_only` or `waitlist` mode.
- **Impersonation** — a super admin can sign in as a user to reproduce a
  support issue. Every session is written to an audit log, and destructive
  actions are blocked while impersonating. `user-impersonation.store` runs
  `StartImpersonation` and `user-impersonation.destroy` runs `StopImpersonation`.

Behind these screens: creating an organization is `organization.create` and
`organization.store` (`CreateOrganization`, with `SeedOrganizationRoles` copying
the role templates into it). Settings are `organization.edit` and
`organization.update`, which call `UpdateOrganization`. The sidebar switcher
posts to `organization-switch.update`, and `SwitchOrganization` points the
session at another organization the user actively belongs to. The member list
is `organization-member.edit`; a role change goes through
`organization-member.update` (`UpdateOrganizationMembershipRole`, or
`SuspendOrganizationMembership` and `ReactivateOrganizationMembership` for
suspension), removal through `organization-member.destroy`
(`RemoveOrganizationMembership`), and `organization-member.bulk` applies one of
those to several members. `AssertNotLastActiveOwner` is the check that keeps the
last owner in. Invitations are listed on `organization-invitation.index`, sent
from `organization-invitation.create` and `organization-invitation.store`
(`CreateOrganizationInvitation`, with `ResendOrganizationInvitation` to resend),
and revoked on `organization-invitation.destroy`
(`RevokeOrganizationInvitation`). The invitee opens
`organization-invitation-acceptance.show` and accepts on
`organization-invitation-acceptance.update`, which runs
`AcceptOrganizationInvitation`.

A person joins an organization through one action, `AddOrganizationMember`.
Accepting an invitation, including the one carried by a registration, goes
through it, and it only ever adds an account that already exists: a new account
is made by `CreateUser` behind `AssertRegistrationAllowed`, so the signup mode
decides who may register before any membership is tried. Two seams sit beside
it with defaults that change nothing: `SeatGuard` (bound to `UnlimitedSeatGuard`)
is asked before a member joins, is reactivated or is invited, and may refuse
with a validation error; `RecountOrganizationSeats` is a unique queued job,
dispatched after commit whenever the set of active members changes (join,
removal, leave, suspension, reactivation, account deletion, archive), and hands
the organization to `SeatSync` (bound to `NullSeatSync`).
Custom roles are built under settings. `organization-role.index` lists the
roles with their member counts, `organization-role.create` and
`organization-role.store` (`CreateOrganizationRole`) add one,
`organization-role.edit` and `organization-role.update`
(`UpdateOrganizationRole`) change its name and permissions, and
`organization-role.destroy` (`DeleteOrganizationRole`) removes it. The choices
are exactly the `PermissionCatalog`. An editor grants only permissions they hold
themselves, a protected role such as owner is read-only, a rename rewrites the
pending invitations that name the role, and a role a member holds or an
invitation names cannot be deleted. Each change writes an audit entry with the
permission diff. Who sees every member's AI proposals is the
`ai.proposals.view_any` permission, not a role name.

A slug cannot be a name the application already uses. The `reserved_slugs` key
of `config/organizations.php` holds the host labels, and the first path segment
of every registered route is reserved on top of that, so a new route reserves
its own name. Renaming to a reserved slug is refused with a validation error,
`CreateOrganization` skips reserved slugs when it generates one, and the
subdomain resolver never resolves a reserved label.
A member can leave on their own and an owner can hand the role on, each behind
a password check and closed to an impersonated session. `organization-leave.store`
runs `LeaveOrganization`, which removes the membership through
`RemoveOrganizationMembership` and moves the person to another organization
they belong to; the last owner and a personal organization are refused.
`organization-ownership-transfer.store` runs `TransferOrganizationOwnership`:
the chosen active member becomes owner and the old owner becomes an admin in one
transaction, with an audit entry for each change.

An owner can archive an organization from the danger zone on the settings page.
`organization.destroy` asks for the password again (`password.confirm`), then
`ArchiveOrganization` soft-deletes the organization and moves every member who
was working in it to another active membership, or to none. A personal
organization cannot be archived. Owners see what they archived on
`organization-archived.index` and bring it back with
`organization-archived.update` (`RestoreOrganization`) while it is inside
`archive_retention_days` of `config/organizations.php`; past that, or for an
organization they never belonged to, the answer is a 404. A daily
`organizations:purge-archived` force-deletes what is past the window and the
cascades remove its data. Stored files are removed first, through the classes in
the `file_purgers` key, which implement `PurgesOrganizationFiles`; temporary
uploads ship with it, and a feature that stores files per organization adds its
own.

An organization can lock itself to a network and end idle sessions. An owner
or admin opens `organization-security.edit` and saves on `organization-security.update`
(`UpdateOrganizationSecurity`) a list of up to 50 IPv4 or IPv6 addresses or
CIDR ranges, each with an optional label, and an optional idle timeout in
minutes, bounded by `idle_timeout_bounds` in `config/organizations.php`.
`EnforceOrganizationNetworkPolicy` refuses requests from outside the list with
a 403 on the web, on `/api/v1`, on the remote MCP endpoint (`routes/ai.php`, when
`AI_MCP_REMOTE` is on) and, with no exemption for super-admins, during
impersonation; the platform `/admin` screens are held to the allowlist of the
organization the admin has open, with no exemption. Logout, the organization
switch, leaving an organization, organization creation and the
profile, password, two-factor, passkey and email-verification routes stay
reachable so no one is locked out of their account. Saving a list that leaves
out the saver's own address is refused unless they confirm with their password.
Two-factor can also be required by role. On `organization-security.edit` an owner or admin saves on `organization-two-factor-policy.update` (`UpdateTwoFactorPolicy`) the roles whose holders need it and a number of grace days, 0 to 90. `TwoFactorPolicy` decides who is held: the clock starts at the member's first request while the requirement applies and is stored per membership, so one organization's clock never decides for another. During grace nothing is blocked and a banner shows the deadline; at 0 days, or after the deadline, `EnsureTwoFactorEnabled` holds the member on the setup screen. The organization-wide switch follows the same days.

`EnforceOrganizationIdleTimeout` signs a member out of the web app after the
idle minutes, capped by the session lifetime. Set `TRUSTED_PROXIES` when the app
runs behind a load balancer so the address checked is the visitor's. The audit
log records a count of ranges, never the ranges.

An organization can have a logo. On the settings page an owner or admin uploads a PNG,
JPEG or WebP of at most 1 MB and 1024 by 1024 pixels with
`organization-logo.store` (`UpdateOrganizationLogo`) and removes it with
`organization-logo.destroy`. SVG is refused because it can carry script. The
file goes through the temporary-upload path: `ScanTempUpload` scans it,
`PromoteTempUpload` lets it out only on a clean verdict, and only then is it
re-encoded with GD (which drops its metadata) and copied to the public disk
under `organization-logos/<organization id>/`. Replacing or removing the logo
deletes the old file, and `PurgeOrganizationLogo`, registered under
`file_purgers` in `config/organizations.php`, deletes the directory when an
archived organization is purged. Without the GD extension the file is stored as
uploaded. The logo shows in the sidebar switcher, with the organization's
initials when there is none.

A member can have a profile picture, the first use of the media library. On
the profile settings page (`user-profile.edit`) a signed-in member uploads a PNG,
JPEG or WebP of at most 1 MB and 1024 by 1024 pixels with `member-avatar.store`
and removes it with `member-avatar.destroy`. The picture belongs to the member's
membership of the open organization, so each organization can show a different
one. A file becomes media only through `AttachScannedMedia`: `ScanTempUpload`
scans it, `PromoteTempUpload` lets it out only on a clean verdict, and the
temporary copy is deleted either way. Another organization's upload is a 404.
Media has no conversions (`config/media-library.php`), and `PurgeOrganizationMedia`,
registered under `file_purgers` in `config/organizations.php`, deletes the files
when an archived organization is purged. The picture shows in the user menu and
in the members list (`organization-members`).

Support access puts the organization in charge of that impersonation. A member
with the `support.manage` permission grants platform staff access for
1 to 72 hours on the settings page (`support-access.index`,
`support-access.store`), optionally with a reason, and revokes it at any time
(`support-access.destroy`). Granting again extends the one active grant. By
default staff cannot start an impersonation in an organization without an
active grant, and a running impersonation ends on the next request once its
grant expires, is revoked, or the session moves to an organization without one.
The page lists past grants and which staff used each. The `GrantSupportAccess`
and `RevokeSupportAccess` actions do the work, and `config/impersonation.php`
holds the `require_customer_grant` switch and the 72-hour maximum.

An owner can download the organization's data. Requesting an export on
`organization-export.store` runs `RequestOrganizationExport`, which refuses a
second request while one is pending or building; a queued job writes one
JSON-lines file per table of every model that uses `BelongsToOrganization`, the
promoted uploads and the logo, plus a manifest of row counts and checksums, and zips them. Two more files cover access: `memberships.jsonl` (one row per membership with the member's name, email and role names) and `roles.jsonl` (the organization's roles with their permission names), built by `OrganizationAccessExport` with named user columns only. Credentials
(webhook secrets, token hashes, signatures, passwords) are never written. The
list is `organization-export.index`, the signed 30-minute download is
`organization-export.download`, and the file expires after seven days
(`export_retention_days` in `config/organizations.php`), when
`organizations:prune-exports` deletes it and also marks an export stuck in
pending or building for longer than `export_stale_after_minutes` as failed. The `organization.export`
permission belongs to the owner role only.

An organization can prove it controls a DNS name, which later features build on
(email-domain join, custom hosts). A member with the `domains.manage` permission
claims a name on the settings page (`organization-domain.index`,
`organization-domain.store`), publishes the TXT record the page shows at
`_starter-verify.<name>`, and checks it (`organization-domain.verify`,
rate-limited to 10 attempts an hour per organization). Names can be removed
(`organization-domain.destroy`). `AddOrganizationDomain`,
`VerifyOrganizationDomain` and `RemoveOrganizationDomain` do the work. An
unverified claim never blocks another organization, only one organization holds a
verified name, and a name another organization holds fails with the same message
as a missing record. Email claims refuse public providers. Every day
`domains:recheck` looks the record up again and drops the verification after
`recheck_max_failures` misses in a row, telling the domain managers.
`config/domains.php` holds the record prefix, the provider list and both limits.


### Pages

A public landing page at `/`, a features page for every section of this file at
`/features` and the developer docs at `/docs` (rendered from `FEATURES.md`,
`SETUP.md` and `wiki/`, so they cannot drift from the code), a Markdown blog (`content/blog/*.md`, drafts hidden
in production), a changelog page rendered from `CHANGELOG.md`, `/sitemap.xml`,
`/robots.txt` and a reusable SEO head component (description, canonical, Open
Graph, Twitter) with no CMS, a dashboard behind auth and email verification
(count widgets plus a deferred API-requests chart with a skeleton fallback),
and the auth and settings screens listed above. Everything else is yours to
build.

The public routes are `home`, `blog.index`, `blog.show`, `docs.index`,
`docs.show`, `features.index`, `features.show` and, only while billing is on,
`pricing`. The blog is read by
`LoadBlogPosts`, the docs by `LoadDocPages` and `GroupDocPages`, and the features
pages by `LoadFeatureSections` and `GroupFeatureSections`. `ParseFrontMatter`
reads the header of each file, `ExtractNamedFeatures` and `InjectFeatureAnchors`
turn every named feature in this file into a link target, `RenderMarkdown` turns
the Markdown into safe HTML (raw HTML is escaped) and `RewriteDocLinks` points
links between wiki pages at the right `/docs` URL. The `site` file in `config/`
holds the paths they read.

The terms and the privacy notice are Markdown files in `content/legal/`, served
at `legal.show` (`/legal/terms` and `/legal/privacy`) and read by
`LoadLegalPage`. Each file carries a quoted `version` in its front matter; both
pages are in the sitemap and the footer.

### Interface

- Inertia v3 + React 19 single-page experience with server-side routing.
- Two app shells (sidebar or header nav) and three auth layouts (simple, card,
  split) — swap by changing one import.
- shadcn-style component set on [Base UI](https://base-ui.com) primitives
  (`base-nova`), so keyboard navigation, focus management, and ARIA come for
  free.
- Tailwind v4, responsive down to mobile, collapsible sidebar with persisted
  state.
- Password fields have a show/hide toggle with a proper `aria-label`.
- A cookie banner that appears only when analytics is configured and Do Not Track
  is off. Accept and decline look the same, the answer lives in the first-party
  `cookie_consent` cookie, and a "Cookie settings" link in the footer and the
  user menu reopens it (`resources/js/components/cookie-consent.tsx`).
- Semantic value components in `resources/js/components/value` for the values
  every app renders the same way and formats differently on every page: `Money`,
  `Percent`, `DateValue`, `RelativeTime`, `BooleanPill`, `StatusBadge`,
  `EmailValue`, `UrlValue`, `PhoneValue`, `TagList`, `CodeValue`, `LongText`, and
  the `EmptyValue` the rest fall back to. Hand any of them `null` and you get one
  em-dash with a screen-reader label, never `NaN`, `null` or `Invalid Date`.
  Formatting goes through the platform's `Intl` APIs, so currency, number and
  date rendering follow the locale instead of a hand-rolled helper. `/_value-gallery`
  renders all of them, with a value and without, outside production (route
  `value-gallery`); `/_block-gallery` (route `block-gallery`) does the same for
  the AI block components.
- Breadcrumbs, flash toasts (Sonner, flashed from the server with
  `Inertia::flash('toast', ...)`), loading spinners on every submit, and inline
  field errors.
- Small hooks for the fiddly parts: clipboard copy for recovery codes, initials
  for avatars, mobile breakpoint and navigation, current URL, appearance.
- One entry (`resources/js/app.tsx`) for the browser and SSR through
  `@inertiajs/vite`, built with `bun run build:ssr`. Server rendering is off by
  default (`config/inertia.php`) and, when `INERTIA_SSR_ENABLED=true`, renders
  guest requests only.
- Preload `Link` headers on responses, and `appearance` and `sidebar_state`
  cookies left unencrypted so the server can read them before hydration.
- A contextual help button in the app header opens a drawer with the public
  developer docs page that explains the current screen, with a link to the full
  page. `ResolveHelpTopic` maps the route name (or its longest name prefix) to a
  page through `help_topics` in `config/site.php`; with no mapping there is no
  button. `RenderDocPage` is the one place a docs page is loaded, link-rewritten
  and rendered, shared by the docs site and the drawer's JSON route `help.show`.

### The UX layer

Eighteen pieces, all server-driven. The browser renders state it was handed; it
never decides what a person is allowed to see.

1. **Scoped search endpoint** — one `GET /search` across every registered
   resource, authorized per resource and scoped to the current organization
   before it matches anything (`app/Http/Controllers/SearchController.php`).
2. **⌘K command palette** — search results, navigation and actions in one
   keyboard-first surface (`resources/js/components/command-palette.tsx`).
3. **Server-driven list kit** — search, sorting, pagination and rendering for
   any resource from one component and one trait
   (`resources/js/components/data-table.tsx`,
   `app/Http/Controllers/Concerns/ListsResources.php`).
4. **Faceted filters** — filters declared per resource, with counts, applied in
   the query (`app/Support/ResourceFilter.php`,
   `resources/js/components/data-table-filters.tsx`).
5. **URL state that round-trips** — filters, sort, page and columns serialize
   into the query string and parse back out, so a link reproduces the screen.
   One pair of methods owns the encoding (`app/Support/ResourceQuery.php`).
6. **Column controls** — per-table column visibility and widths, remembered in
   `localStorage` because they are machine-local, not shareable.
7. **Bulk actions** — explicit ids or an `allMatching` predicate the server
   re-runs against the scoped query, walked with `lazyById()`, gated per record
   (`app/Actions/ApplyBulkAction.php`).
8. **CSV and Excel export** — the same scoped, filtered query as the list, streamed,
   as CSV or `.xlsx` depending on the `Accept` header. Never rebuilt, because a filtered export that drops the scope is a bulk leak.
9. **Saved searches** — a filter set saved per organization and user, restored
   from the list header (`app/Http/Controllers/SavedSearchController.php`,
   `resources/js/components/data-table-views.tsx`).
10. **Detail drawer** — `?peek=<id>` opens a record beside the list, resolved
    through the same scoped lookup, so a foreign id is a 404
    (`resources/js/components/detail-drawer.tsx`).
11. **Live notifications** — a bell with an unread count that polls the database
    and upgrades to a websocket when Reverb is configured
    (`resources/js/components/notification-bell.tsx`,
    `app/Support/OrganizationDatabaseChannel.php`).
12. **Notification preferences** — per-user, per-channel, at
    `/settings/notifications`.
13. **Precognition forms** — live validation against the same form request the
    submit uses; a parity test fails when the two drift
    (`app/Support/PrecognitionAllowlist.php`).
14. **Onboarding checklist and gate** — a step registry, a checklist, a skip, and
    middleware that routes a new owner into it
    (`app/Onboarding/StepRegistry.php`, `app/Onboarding/Checklist.php`).
15. **Bulk import** — registry-driven, one class per import, reading CSV or `.xlsx`,
    with a template download, a batch view that polls until the job is done, a retry
    and a spreadsheet of the failed rows (`import.errors`) (`app/Imports/ImportRegistry.php`,
    `app/Imports/ImportRunner.php`).
16. **Scanned temporary uploads** — a file is stored as a temporary record and
    scanned before it is promoted; `NullScanner` promotes on trust and says so
    through `app:doctor` (`app/Support/Scanners/`).
17. **Brand theming** — a full palette derived from an organization's two brand
    colours, with every contrast pair measured
    (`app/Support/BrandPalette.php`, `php artisan brand:preview`).
18. **Localization and motion** — copy from `lang/<locale>/` through
    `resources/js/lib/i18n.ts`, with a key missing from any locale failing the
    suite; durations from `resources/js/lib/motion.ts`, which answers zero under
    reduced motion.

Behind these pieces: the bell marks one notification read on
`notification.update` and all of them on `notification.update-all`. Saved
searches are opened on `saved-search.show`, created on `saved-search.store`,
renamed on `saved-search.update` and deleted on `saved-search.destroy`. The
onboarding checklist is `onboarding.show` and can be dismissed on
`onboarding.skip`. Imports start at `import.create` (with a template from
`import.template`), upload on `import.store`, report progress on `import.show`,
re-run failed rows on `import.retry` and hand back the original file on
`import.download`. `SearchResources` answers the palette search across every
registered resource, `ExportResource` streams the CSV, and `PromoteTempUpload`
is the only way a file leaves quarantine.

## Platform

### API and operations

The trust layer under the product — every piece scoped to the organization the
credential resolves, never to a header or a route parameter.

1. **API tokens** — per-organization tokens created from settings, shown once
   and stored hashed, with scoped abilities, expiry and rotation
   (`app/Actions/CreateApiToken.php`, `app/Models/ApiToken.php`). A token can be
   pinned to addresses at creation, failed authentication is throttled per
   address, and last use is written once a minute
   (`app/Http/Middleware/EnforceTokenNetworkPolicy.php`).
2. **Read and write API** — a registry-driven JSON surface at `/api/v1`
   listing exactly the resources the spine registers; a foreign id is a 404
   (`routes/api.php`, `app/Http/Controllers/Api/ResourceController.php`). Reads
   accept `include=<relation>` for the relations a resource allows
   (`ResourceContract::includes()`, `app/Support/ResourceQuery.php`). A resource
   that also implements `app/Resources/WritableResource.php` gains `POST`,
   `PATCH` and `DELETE` and a `write:<key>` token ability, answered by
   `app/Http/Controllers/Api/ResourceWriteController.php`; organization
   invitations are the first (`UpdateOrganizationInvitationRole` changes the
   role of a pending one). Writes run `EnforceIdempotencyKey`, check the policy
   of the token's user, refuse a role above that user's own, and answer a full
   organization with a 422 carrying `code: seat_limit_reached`
   (`app/Exceptions/SeatLimitReached.php`). Generated docs: `GET /docs/api`
   (Stoplight Elements) and `GET /docs/api.json` (OpenAPI 3.1), built by
   `dedoc/scramble` on each request (`config/scramble.php`,
   `app/Providers/AppServiceProvider.php`). Every registered resource is listed
   from the registry, with its schema, abilities and errors
   (`app/Support/ApiDocs/ResourceDocument.php`). Both need a signed-in, active
   account, with two-factor set up where the organization requires it. The
   `viewApiDocs` gate decides who may read them, in every environment. `API_DOCS_ENABLED=false` makes
   both a 404 (`app/Http/Middleware/EnsureApiDocsEnabled.php`).
3. **Usage and rate tiers** — every API request logged, per-plan rate tiers
   from config, and a tenant usage dashboard reading the same rows
   (`app/Http/Middleware/ApplyRateTier.php`, `config/api.php`).
4. **Audit log** — an append-only record of who did what, with retention and
   `audit:prune` (`app/Listeners/RecordModelActivity.php`,
   `app/Models/Activity.php`).
5. **GDPR** — a queued personal-data export and an anonymising deletion with a
   purge window (`app/Jobs/BuildGdprExport.php`,
   `app/Actions/DeleteAccount.php`).
6. **Health** — a `/health` endpoint reporting database, cache, queue,
   schedule, disk and debug-mode checks
   (`app/Http/Controllers/HealthController.php`).
7. **Error reporting and analytics seams** — Sentry and PostHog wired but
   silent until their keys exist (`config/services.php`,
   `app/Support/Analytics/`). With a PostHog key set, a request that has a
   session sends nothing until the visitor accepts the cookie banner
   (`app/Support/Analytics/CookieConsent.php`).
8. **Signed outgoing webhooks** — per-endpoint secrets, Standard Webhooks
   headers (`webhook-id`, `webhook-timestamp`, `webhook-signature`, secrets
   shaped `whsec_<base64>`), a retry ladder, deactivation after repeated
   failures and an SSRF guard that re-checks the resolved address
   (`app/Webhooks/`, `app/Jobs/SendWebhookDelivery.php`).
9. **Admin control plane** — a super-admin area on the same list kit, gated by
   the `platform` ability behind a 404 (`app/Admin/AdminResources.php`,
   `app/Http/Middleware/EnsurePlatformAdmin.php`). It also writes
   announcements: scheduled, per-organization or global banners that members
   dismiss for good (`app/Models/Announcement.php`,
   `app/Actions/DismissAnnouncement.php`,
   `resources/js/components/announcement-banners.tsx`). A platform admin can
   also disable and re-enable a user from the users page: sessions end, tokens
   for `/api/v1` and the remote `/mcp` endpoint are refused but kept, and the seat is released
   (`app/Actions/DisableUser.php`, `app/Actions/EnableUser.php`). Banner text is
   inline Markdown, rendered to a small safe fragment
   (`app/Actions/RenderInlineMarkdown.php`).
   The organization pickers on the credit and announcement forms search on the
   server, twenty matches at a time (`app/Actions/FindOrganizationOptions.php`,
   `resources/js/components/searchable-select.tsx`).
10. **Idempotency keys for API writes** — `app/Http/Middleware/EnforceIdempotencyKey.php`
    makes a POST, PATCH or DELETE safe to retry: the first request with an
    `Idempotency-Key` runs and its response is stored in
    `app/Models/ApiIdempotencyKey.php`, an identical retry gets it back with
    `Idempotency-Replayed: true`, the same key with a different body is a 422, a
    retry while the first still runs is a 409, and a 5xx is never stored. Keys are
    per token. `config/api.php` holds `idempotency_hours` (24) and
    `idempotency_required` (a POST without the header is a 400);
    `api:prune-idempotency-keys` deletes expired keys hourly.
11. **Billing core** — the organization is the Stripe customer
    (`app/Models/Organization.php` uses Cashier's `Billable`). Every outgoing call
    goes through `app/Billing/BillingGateway.php`, with the Cashier adapter in
    `app/Billing/CashierBillingGateway.php`. Stripe's events arrive on
    `billing.webhook` (`POST /stripe/webhook`,
    `app/Http/Controllers/StripeWebhookController.php`): the route answers 404
    until `STRIPE_WEBHOOK_SECRET` and `STRIPE_SECRET` are set, the signature is
    always checked, a replayed event id is ignored for 24 hours, and the handler
    runs as the organization that owns the customer. Each handled event writes
    one audit entry (`app/Listeners/RecordBillingEvent.php`: type, price,
    status, quantity, never the payload or card data). Archiving an organization
    cancels its subscription at the period end, restoring resumes it, and
    `organizations:purge-archived` cancels it at once
    (`app/Jobs/SyncOrganizationSubscription.php`). `config/install.php` carries a
    `billing` layer that lists the files to drop; with blank keys nothing calls Stripe.
12. **Payment standing** — `app/Actions/ResolveBillingStanding.php` turns an
    organization's newest subscription into one of three
    `app/Enums/BillingStanding.php` cases. Good: billing off, a personal
    organization, no subscription (the free plan), or any healthy status, which
    includes a cancellation that has not reached its end date. Grace: `past_due`
    or `incomplete` for fewer than `past_due_grace_days` (7, in
    `config/billing.php`); a banner shows and everything works. Restricted: past
    the grace period, `unpaid` or `incomplete_expired`. A restricted
    organization is read-only through `app/Http/Middleware/EnsureOrganizationInGoodStanding.php`:
    GET and HEAD pass, a write on the API answers 402 with code
    `billing_restricted`, and a write on the web redirects to `settings/billing`,
    except billing, `logout`, the account and the Stripe webhook. The standing
    is shared to every page as `billing.standing` and shown by
    `resources/js/components/billing-standing-banner.tsx`.

Where to find these: the API answers on `api.catalogue` (the list of
resources), `api.resources.index` and `api.resources.show`, and writes on
`api.resources.store`, `api.resources.update` and `api.resources.destroy`. Tokens are created
and revoked on the `api-token.*` routes above (`CreateApiToken` and
`RevokeApiToken`). `organization.api-usage` shows what the API served, built by
`SummarizeApiUsage`, with a "Worth a look" list of tokens rated by `AssessApiTokenRisk` (`api.risk` in `config/api.php`, digest switch `API_RISK_DIGEST`), and `organization.ai-usage` shows AI runs and cost, built by
`SummarizeAiUsage`; `audit-log.index` is the audit log. Webhook endpoints are
managed on `webhook.edit`, `webhook.store`, `webhook.update` and
`webhook.destroy` (`CreateWebhookEndpoint`), and a failed delivery is re-sent
from `webhook.replay` (`ReplayWebhookDelivery`). The admin area is `admin.index`
and `admin.pages`; announcements are written on `admin.announcements.create`,
`admin.announcements.store`, `admin.announcements.edit`,
`admin.announcements.update` and `admin.announcements.destroy`
(`SaveAnnouncement`), shown to members through `VisibleAnnouncements` and
dismissed on `announcement.dismiss`. An admin adds AI credit to an organization
on `admin.ai-credits.create` and `admin.ai-credits.store`, which run
`GrantAiCredits`. An admin switches an account off and on at `admin.users.update`, which runs
`DisableUser` or `EnableUser`. `SyncPermissions` creates any permission in the catalog that
is missing from the database and reports the ones the catalog no longer knows.

Platform settings are the switches an admin flips for the whole platform rather
than for one organization. The admin settings page (`admin.settings.edit` and
`admin.settings.update`, `app/Http/Controllers/Admin/AdminPlatformSettingController.php`)
holds the signup mode (open, invite only or waitlist) and a platform-wide AI
kill switch. `app/Actions/UpdatePlatformSettings.php` saves them and writes an
audit entry with the old and new value for each change, and
`app/Support/PlatformSettings.php` reads them through a 60 second cache, with
`config/platform.php` supplying the defaults when no row exists or the database
cannot be read.
Every audit row is also chained to the one before it: `AppendToAuditChain`
hashes the row onto its organization's chain (one more chain covers the
platform's own entries) while holding a lock on that chain's `audit_chains`
row, and the model refuses to edit or delete a row. `php artisan audit:verify`
walks each chain daily and exits 1, naming the chain and the first bad row, when
a row was edited, removed, re-ordered or cut off the tail; `audit:prune` moves
the chain's anchor to the last row it deletes, so a pruned log still verifies.
The causer is not hashed, so the GDPR anonymisation of an author stays legal.

### Billing

**Billing core** — the organization is the Stripe customer
(`app/Models/Organization.php` uses Cashier's `Billable`). Every outgoing call
goes through `app/Billing/BillingGateway.php`, with the Cashier adapter in
`app/Billing/CashierBillingGateway.php`. Stripe's events arrive on
`billing.webhook` (`POST /stripe/webhook`,
`app/Http/Controllers/StripeWebhookController.php`): the route answers 404
until `STRIPE_WEBHOOK_SECRET` and `STRIPE_SECRET` are set, the signature is
always checked, a replayed event id is ignored for 24 hours, and the handler
runs as the organization that owns the customer. Each handled event writes
one audit entry (`app/Listeners/RecordBillingEvent.php`: type, price,
status, quantity, never the payload or card data). Archiving an organization
cancels its subscription at the period end, restoring resumes it, and
`organizations:purge-archived` cancels it at once
(`app/Jobs/SyncOrganizationSubscription.php`). `config/install.php` carries a
`billing` layer that lists the files to drop; with blank keys nothing calls Stripe.

The billing page is `organization-billing.show` (`GET /settings/billing`,
`app/Http/Controllers/OrganizationBillingController.php`), behind
`billing.manage` and the organization policy's `manageBilling` check; billing
switched off or a personal organization answers 404. It shows the plan, the
status, seats in use against the plan's seats, the card brand with its last
four digits and, for a cancelled subscription, the end date
(`app/Data/BillingSummaryData.php`). `organization-billing.checkout`
(`app/Http/Controllers/OrganizationBillingCheckoutController.php`) runs
`StartBillingCheckout` and sends the owner to Stripe's hosted Checkout for a
plan and interval from the catalog, with one seat per member; a plan with fewer
seats than are in use is refused. `organization-billing.portal` runs
`OpenBillingPortal` (`app/Http/Controllers/OrganizationBillingPortalController.php`)
and opens Stripe's customer portal. Both write an audit
entry, and both return to the page through a named route, never a request value.

**Free trials** — a plan with `trial_days` (`config/billing.php`; Pro reads
`BILLING_PRO_TRIAL_DAYS`, blank by default, 3 or more) starts its Checkout with
a free trial, card up front, for an organization that has never had a
subscription (`app/Billing/TrialEligibility.php`). A trial that loses its
payment method is cancelled. During it the organization has the paid plan, and
`app/Actions/GrantTrialCredits.php` grants `ai_credit_micros.trial`, or the
monthly AI credit prorated to the trial length, once per organization; the
zero-subtotal first invoice grants nothing. `customer.subscription.trial_will_end`
queues a mail to the active owners (`app/Notifications/TrialEndingNotification.php`),
unless the subscription ends at or before the trial end. The billing
page shows the trial's end date, and the trial length on an eligible plan.

**Automatic top-up** — an owner can let the app buy a credit pack when the AI
balance falls below a chosen threshold (`app/Actions/RunAiAutoTopUp.php`, settled by
`SettleAiAutoTopUp`). The choice is saved on `organization-billing.auto-top-up` by
`UpdateAiAutoTopUp`. It is off for the platform until `BILLING_AI_AUTO_TOP_UP=true`,
needs recorded consent and an `active` subscription, and stops itself, with a mail to the active owners,
on a refused card, a missing card or a subscription that is no longer `active`;
the owner then agrees again. The owners are found by `ResolveBillingRecipients`. The monthly limit is the owner's, up to
`billing.auto_top_up.max_per_month`. Run the Stripe test-mode checks in
`wiki/operations/ops-billing.md` ("Before switching on") first.

**Payment-failed notice** — `invoice.payment_failed` tells the active owners once per
invoice, by mail and in the app, with a link to the billing page
(`app/Notifications/PaymentFailedNotification.php`). Stripe's retries share the invoice
id, so they send nothing more; a first checkout payment and an archived organization
send nothing. Each owner can switch either channel off in the notification settings.

**Stripe Tax** — off by default. With `BILLING_TAX_ENABLED=true`
(`config/billing.php`, `tax.enabled`), `app/Providers/AppServiceProvider.php`
turns on Cashier's tax calculation, so the plan and credit-pack Checkouts ask
Stripe to calculate tax and collect a tax ID, and
`app/Billing/CashierBillingGateway.php` lets Checkout save the address to the
customer. It needs a Stripe Tax registration and a `tax_behavior` on each price.
The application stores no address or tax ID, and the billing page shows none.

**AI credit in billing** — a paid plan grants AI credit each billing period: on
`invoice.payment_succeeded` for a `subscription_create` or `subscription_cycle`
invoice (or a `subscription_update` with a positive non-proration line), `app/Actions/GrantPlanCredits.php` reads the plan from the invoice
line's price and grants that plan's `ai_credit_micros` for the interval
(`config/billing.php`); a proration, an unknown price or the free plan grants
nothing. One-off packs (`credit_packs` in `config/billing.php`,
`app/Billing/CreditPackCatalog.php`) are bought through
`organization-billing.credit-pack`
(`app/Http/Controllers/OrganizationBillingCreditPackController.php`), which runs
`StartCreditPackCheckout` and opens a Stripe payment Checkout; a pack without a
price is hidden. The webhook grants the pack on `checkout.session.completed` or
`checkout.session.async_payment_succeeded` only when the session is a paid
`payment` (`app/Http/Controllers/StripeWebhookController.php`). Every grant from
Stripe carries its Stripe id (invoice or session) as the ledger's
`external_reference`, unique per organization, so a replay under a new event id
grants nothing twice (`app/Actions/GrantAiCredits.php`). With billing on, a run
is refused when the balance minus held reservations and the estimate would go
below zero (`app/Support/AiQuota.php`, `ai.credits.enforce_balance`); the
monthly budget cap stays separate and a pack does not lift it. Credit rolls over
and does not expire. The billing page shows the balance and the buy buttons.

**Seat limits and quantity sync** — with billing on, the plan's `max_seats`
(`config/billing.php`) is enforced by `app/Billing/PlanSeatGuard.php`, the one
place seats are counted: active members of active users plus pending
invitations, with suspended members free (`seat_counts.pending_invitations`
switches the invitations off). It counts under a lock on the organization
row, in every signup mode, and refuses with a `seats` validation error
(`app/Exceptions/SeatLimitReached.php`); existing members are never removed
by a downgrade. `organization-invitation.create` shows seats used against the
limit. `app/Billing/StripeSeatSync.php` sends the active-member count (at
least `seat_sync_minimum`) to Stripe through the gateway only when it differs
from the subscription, prorated unless `billing.prorate` is false, and
`billing:sync-seats` reconciles every subscribed organization daily.

**Public pricing page** — `/pricing` (`pricing`,
`app/Http/Controllers/PricingController.php`) lists the default plan and every
plan with a Stripe price, in catalog order, and is a 404 (also in the nav,
footer and sitemap) while billing is off. Each plan shows its seat cap, its
enabled features and its trial length. The amount is the plan's `amounts` in
`config/billing.php`, micros per member for one interval, set through
`BILLING_PRO_AMOUNT_MICROS_MONTHLY` and `_YEARLY`; a blank amount reads "Price
shown at checkout", never 0. No Stripe price id reaches the browser.
`app/Billing/PlanCatalog.php` `lineFor` returns a subscription's plan, interval
and seat quantity as a `PlanLine`, from its own price or, when it holds several
items, from the first item whose price is in the catalog.

**Metered billing** — a plan can carry a usage price on top of its seat price,
off until `STRIPE_METER_API_REQUESTS` and the plan's usage price
(`STRIPE_PRICE_PRO_API_REQUESTS_MONTHLY` and `_YEARLY`) are set. The usage
price joins the plan price as a second line of the same Checkout, with no
quantity, and a yearly plan needs a yearly usage price. `billing:report-usage`
(`app/Actions/ReportOrganizationUsage.php`) runs hourly, freezes each window of
billable API requests (every logged request but 402, 429 and 5xx, remote MCP
calls included) as a
`usage_reports` row, and sends it to Stripe's Billing Meters with the row id as
the event identifier, so a retry counts once. A report is never resent more than
23 hours after its first attempt. Usage during a trial, and from before the
usage price was added to the subscription, is not reported. The command exits
non-zero when a report was given up on or a subscription holds a usage item no
configured price explains.
`app/Billing/UsageMeter.php` is the seam for another meter. The customer
portal cannot change the plan of a subscription with a usage line.

**Revenue PDF** — `/admin/revenue/pdf` (`admin.revenue-pdf`) downloads the revenue figures and the
monthly movement as a PDF, rendered by the dompdf driver of `spatie/laravel-pdf`
(`config/laravel-pdf.php`); it is a 404 while billing is off.

**Revenue metrics** — `/admin/revenue` (`admin.revenue`,
`app/Http/Controllers/Admin/AdminRevenueController.php`) shows a platform admin
the MRR now, the paying, trialing and unpriced subscriptions, 30-day customer
and revenue churn (`app/Actions/SummarizeRevenue.php`), an MRR chart and a monthly chart of new, expansion,
contraction and churned MRR; it is a 404 while billing is off. MRR is the list
price per seat times the seats of each `default` subscription that is `active`
or `past_due` and has not ended (yearly divided by 12, rounded down), read
through `PlanCatalog::lineFor` in `app/Billing/RevenueCalculator.php`; trials,
unpaid and incomplete subscriptions, tax, discounts, credit packs and metered
usage are left out. A paying subscription on an unknown plan or amount is
counted as unpriced and keeps its last counted value, never 0.
`billing:snapshot-revenue` (`app/Actions/CaptureRevenueSnapshot.php`) writes one
`revenue_snapshots` row a day at 00:10 and splits the change into new,
expansion, contraction and churn so that each day's MRR equals the previous
day's plus the movement; churn is what remains, so a purged organization still
balances. The first snapshot is a baseline with no movement, and none is
written while a paying subscription is unpriced. After that, a change to
`amounts` shows as expansion or contraction, but a subscription that was
unpriced at its last snapshot and gets a price later is reported as new. A
movement is filed under the day it was captured. Churn reads "Not enough
history" until a snapshot is 30 days old, and again when the newest one that old
is more than 45 days back.

## Developer experience

### Architecture

- **Actions** — business logic lives in single-method `app/Actions` classes,
  callable from controllers, jobs, commands, or MCP tools.
- **Cruddy by design** — controllers stay at `create`/`store`/`edit`/`update`/
  `show`/`destroy`, one resource each. An architecture test forbids controllers
  from being used anywhere but routes.
- **Resource spine** — one adapter per user-facing model in
  `app/Resources/Definitions`, auto-discovered by `ResourceRegistry` (cached with
  `php artisan resource:cache`). `ResourceContract` has 13 methods, all required, none with a
  default. `key()` and `label()` name the resource; `model()`, `dataClass()` and
  `policy()` say which Eloquent model, Data class and policy it maps to
  (`policy()` may return `null`); `url(Model)` builds the link to a record from
  Wayfinder helpers, which stops `switch (result.type)` branching from appearing
  on the frontend. `searchable()`, `sortable()`, `filters()` and `columns()`
  declare what the list kit, search and CSV export may touch; `recordLabel()` and
  `recordDescription()` (nullable) title a record in results; `scopedQuery()` is
  the organization-narrowed base query, which the `ScopedToOrganization` trait
  helps build. Search, the list kit, the read API and the AI tools all read from
  this one adapter. `searchQuery()`, `visibleTo()` and `actions()` stay absent,
  because nothing consumes them yet.
- **Form requests** for every write, with a reusable `ValidEmail` rule.
- **UUID primary keys** on users, hidden sensitive attributes, and typed
  `@property-read` docblocks on the model.
- `declare(strict_types=1)` and `final` classes everywhere, enforced by Pest's
  strict architecture preset.

### Multi-tenancy

- `OrganizationContext` is a singleton holding the current organization.
  `runAs()` binds one for the duration of a closure, which is how tests and
  queued jobs set the tenant.
- `BelongsToOrganization` adds a global scope plus automatic `organization_id`
  filling. Scoped models are filtered everywhere, including relations.
- **Fail-closed by default** — with no organization bound, a scoped query throws
  `OrganizationContextMissing` rather than returning every row.
  `ORGANIZATIONS_STRICT=false` downgrades that to an empty result, which is only
  useful while migrating an existing database.
- Three resolvers ship behind one interface: `session` (default), `subdomain`,
  and `single` for apps that will only ever have one organization. Swap with
  `ORGANIZATIONS_RESOLVER`.
- **Subdomain navigation.** In `subdomain` mode a signed-in member who reaches
  an organization page with no organization bound is redirected to their home
  organization's subdomain (`FindHomeOrganization` picks it: the current one, or
  the first by name). The sidebar switcher moves the browser to the chosen
  organization's subdomain. Set `SESSION_DOMAIN` so one sign-in covers them all.
- Jobs that touch scoped models implement `OrganizationAware` and return
  `WithOrganizationContext` from `middleware()`, so the tenant survives the
  queue instead of leaking from whichever job ran before.
- Escaping the scope is possible but deliberate: `withoutOrganizationScope()`.
- **Host classifier.** `App\Support\HostClassifier::classify()` returns an
  `App\Enums\HostKind` for a request host: `Apex` (the host of `app.url` plus
  `organizations.apex_hosts` in `config/organizations.php`), `OrganizationSubdomain`
  (exactly one non-reserved label left of an apex host), `CustomDomain` (any other
  name) or `Unknown` (an IP literal, an empty host, a reserved or nested label).
  The `subdomain` resolver asks it instead of matching strings on `app.url`.
- **Custom domains.** A fourth resolver, `domain` (`DomainOrganizationResolver`),
  is a superset of the others: an apex host defers to the session, an
  organization subdomain to the slug, and a custom host to a verified
  `purpose = host` claim from the Domains settings page, cached 60 seconds per
  host and forgotten when the claim is removed or loses verification. An
  unverified host resolves to nothing, and a host whose organization the user
  does not belong to never falls back to another of theirs. In `domain` mode the
  `RedirectCustomDomainToApex` middleware sends every path on a custom host to
  the same path on the main host, because sign-in never happens there. For
  on-demand TLS, `GET /.well-known/starter-domain-check?domain=` (route
  `well-known.domain-check`, 60 requests a minute) answers 200 for a verified
  host and 404 otherwise. Domains settings shows the CNAME target for host
  claims.

PostgreSQL row-level security is an optional second wall behind that scope, off
by default. `config/database.php` gains `rls.enabled` (env `DB_RLS`, default
false) and a `pgsql_owner` connection, the table owner that runs migrations
with `php artisan migrate --database=pgsql_owner`. The migration
`enable_row_level_security` finds every table with an `organization_id` column
in `information_schema` and adds an `organization_isolation` policy that
matches the `app.organization_id` session setting, or passes when
`app.rls_bypass` is on. With `DB_RLS=true` the app must connect as a role that
does not own the tables and has no `BYPASSRLS`; `RowSecurity` then keeps the
setting in step with `OrganizationContext` (including at the end of a queued
job) and `RowSecurity::bypass()` wraps each deliberate cross-organization read.
With nothing bound and no bypass a query returns no rows. The policies exist
on every PostgreSQL database whether or not `DB_RLS` is on, and the table owner
and any `BYPASSRLS` role skip them, so with `DB_RLS` off the app must connect
as the owner; with it on it must not. `app:doctor` fails in either wrong case.
A null `organization_id` is a platform row on `activity_log`, `announcements`,
`audit_chains` and `impersonation_logs` (a second `platform_rows` policy lets
them be read and written with nothing bound), a write-only row on
`notifications` and `agent_conversations`, and refused on `roles`. A rolled-back
transaction and a finished queue job put the session settings back in step with
the bound organization. A table created by a later migration gets its policy from
`RowSecurity::protectTable('<table>')` (undone by `unprotectTable`), which
the create migration calls; it is idempotent and a no-op off PostgreSQL.
The `subscriptions` and `media` tables (Cashier's and the media library's, adapted
to carry `organization_id`) are organization-owned and under that policy through
`protectTable`; `subscription_items` has no organization column and is reached
through its subscription. `Subscription`, `SubscriptionItem` and `Media` are in
`app/Models`, and `config/media-library.php` points at `App\Models\Media`.

### Authorization

- **Two gates, always** — a policy _and_ a permission. The policy answers "is
  this user allowed near this record", the permission answers "does their role
  include this verb". A test enforces that every policy method checks both.
- RBAC on [spatie/laravel-permission](https://spatie.be/docs/laravel-permission)
  with organization-scoped teams, so the same user can be an owner in one
  organization and a member in another.
- **Permission catalog** — `PermissionCatalog` is the single list of every
  permission, named `<resource>.<verb>`. An unregistered or misnamed permission
  fails the test suite instead of silently denying access.
  `php artisan app:sync-permissions` writes the catalog to the database.
- **Role templates** — `RoleTemplate` holds the global blueprints, cloned into
  each organization when it is created.

### Feature flags

- [Pennant](https://laravel.com/docs/pennant) with a `KnownFeatures` registry:
  every flag is declared there before use, so a typo'd key is a failing test
  rather than a silent `false`.
- Per-organization overrides with an optional expiry, cleaned up by
  `php artisan app:expire-feature-overrides`.
- Impersonation and social login both ship behind flags, off by default.
- The four boolean flags are `ai-assist-enabled` (the assistant and "Draft with
  AI"), `ai-briefing-enabled` (the dashboard briefing), `impersonation-enabled`
  and `social-login-enabled`. Their defaults come from `config/features.php`.
- Five more boolean flags gate what a plan may include, all on by default in
  `config/features.php` so an installation without billing behaves as all-on:
  `custom-roles` (the role builder), `custom-domains` (custom hosts for an
  organization), `domain-join` (email-domain join and access requests),
  `write-api` (the write API) and `media-library` (member profile pictures).
  A plan turns one off in its `features` map in `config/billing.php`. A page
  answers 404 and the write API answers 403 with `plan_feature_unavailable`;
  after a downgrade what exists keeps working and only new ones are refused.
  The `plan-upgrade-notice` component explains it on the screens.
- `api-rate-tier` is a string-valued feature rather than a boolean: it names
  an organization's API rate tier, and its default is `rate_tiers.default` in
  `config/api.php`.
- A flag resolves override, then the organization's plan, then the
  `config/features.php` default. Plans live in `config/billing.php`
  (`default_plan` is `free`, personal organizations stay on it) and are read
  through `App\Billing\CurrentPlan`; a plan's `api_rate_tier` replaces the
  default tier for the `api-rate-tier` feature.

### Type safety

- PHPStan (Larastan) at **level max** across `app`, `config`, `database`,
  `routes`, `public`, and `bootstrap`.
- **100% type coverage** gate — every parameter, property, and return type is
  annotated or the build fails.
- TypeScript checked with `tsc --noEmit`, plus type-aware linting in Vite+.
- **Wayfinder** generates typed TS functions from PHP routes and controllers, so
  a renamed route breaks the frontend build instead of production.
- **Typed payloads**, not just typed routes. Every Inertia payload is a
  `spatie/laravel-data` class in `app/Data` carrying `#[TypeScript]`;
  `spatie/laravel-typescript-transformer` turns those into TS interfaces. Pages
  import the generated type, so a renamed or removed field breaks `tsc` instead
  of rendering `undefined`. Run `composer typescript:generate` after touching
  `app/Data`. `resources/js/types/generated.d.ts` is committed on purpose — CI,
  the editor and a fresh clone all see the types without a build step, and a
  stale file shows up as a diff in review (`app:doctor` checks for exactly that).

### Convention guards

Three architecture tests in `tests/Unit/Conventions/ConventionTest.php` that
fail the build when a new file skips a convention:

- **G1** — every model in `app/Models` has a factory.
- **G4** — every class in `app/Data` carries `#[TypeScript]`, and so does every
  `dataClass()` a registered adapter returns. Without it a Data class silently
  never reaches the frontend types.
- **G5** — every model has a resource adapter. A new model fails CI until you run
  `app:make-resource` or write down why it is exempt.

Exceptions live in `config/conventions.php`, keyed by class with a **reason
string** as the value rather than a flat list, so a reviewer can see why one
exists and a stale one is obvious. Add the exception; never weaken the guard.
Each failure message names the exact command that fixes it.

`tests/Unit/Conventions/UxTokenConventionTest.php` guards the frontend the same
way: it scans every app-owned `.ts` and `.tsx` file under `resources/js`,
including files added later, and fails on a hex colour, a Tailwind `duration-*`
or `delay-*` class, a millisecond or second string, a `setTimeout` or
`setInterval` with an inline non-zero delay, or a numeric `duration:` key.
Colours come from the brand tokens and durations from `resources/js/lib/motion.ts`.
Allowed paths sit under `ux_token_exemptions` in `config/conventions.php`, each
with a reason.
An instruction-integrity test, `tests/Unit/Conventions/InstructionIntegrityTest.php`,
scans `AGENTS.md`, `CLAUDE.md`, every nested `AGENTS.md`, `.ai/`, `.claude/skills/`,
`.claude/hooks/` and `.githooks/` for characters a reviewer cannot see (zero-width
characters, bidirectional overrides, the Unicode tag block, a byte-order mark and
NUL) and names the file, line and code point. It also compares `.mcp.json` with
`tests/Fixtures/mcp-allowlist.json`, so a new MCP server fails until a reviewed
change to the fixture. Both files are protected by `bin/tamper-guard`.

### Testing

- Pest 5 with more than 2,200 tests covering every controller, action, rule, and middleware.
- Coverage gate at `--exactly=100.0` — not a minimum, an exact match, so dead
  code fails the build too.
- Architecture presets (php, strict, laravel, security) catch `dd()` leftovers,
  loose comparisons, non-final classes, and insecure function calls.
- Browser tests through `pest-plugin-browser` and Playwright, with screenshots
  uploaded on CI failure.
- Tests run in parallel, with frozen time, faked sleep, and stray HTTP and
  process calls blocked by default.
- Every page the kit ships is run through axe-core at the strictest level
  (`assertNoAccessibilityIssues(level: 3)`, so minor and best-practice
  violations fail too) — a starter kit's accessibility defects are inherited by
  every application built on it.
- Test Impact Analysis enabled locally — only the tests your change touches run.
  It is deliberately local only (`pest()->tia()->locally()`): CI has no reason
  to trust a map it did not build, so every CI job runs the full suite.
- `composer test:sqlite` reruns the full suite on SQLite nightly, minus the
  `pgvector` group. Postgres is the default everywhere, so the scheduled run
  proves a fork that drops it still gets everything except vector search. The
  two engines disagree on UUID keys, JSON columns, unordered `ORDER BY` and
  case-sensitive `LIKE`; a failure opens an issue.
- Mutation testing weekly. Coverage says a line ran; the mutation score says a
  test actually failed when that line was broken. It reports, it never blocks —
  gating on the score teaches people to write tests that satisfy the mutator.
- `UserFactory` ships `unverified()` and `withoutTwoFactor()` states, and
  `db:seed` creates `test@example.com` / `password` for local sign-in.

### CI and quality gates

One workflow, `.github/workflows/ci.yml`, carries every required check. `verify`
runs `composer verify`, the same gate as the pre-push hook: the full suite with
the browser tests, static analysis, dead code, unused Composer packages, knip,
the wiki lint, `composer audit` and `bun audit`. `secrets` runs gitleaks and
`semgrep` runs the Semgrep scan. A `setup` job builds the frontend once and
uploads it as an artifact for `a11y` (the axe-core browser suite). `advisory`
reports and never blocks.

| Runs                          | What                                                                                      |
| ----------------------------- | ----------------------------------------------------------------------------------------- |
| Blocking, on every PR         | `composer test`, gitleaks, dependency audits, dead code, unused deps, knip, accessibility |
| Scheduled, reports only       | SQLite nightly, mutation score weekly, TIA baseline, SBOM on release                    |
| On a push to a branch in-repo | the autofix bot — formats and commits back, skipped on forks                              |

The split is deliberate: **a gate that blocks a pull request must be fast,
deterministic and about the diff; everything else runs on a schedule and
reports.** Blocking gates people cannot predict get routed around — branch
protection gets loosened, or the team learns which rerun makes red go away.
Mutation testing, the SQLite run and the SBOM are scheduled for that reason,
not because they matter less.

Never lower a threshold to make a gate pass. Baseline the finding with its
reason, or fix the code.

### Tooling

- **Install wizard**: `php artisan starter:install` runs once after
  `laravel new --using=cogneiss/starter`. It sets the organization resolver
  (`--tenancy`) and can remove the AI layer (`--no-ai`) and the Stripe billing
  layer (`--no-billing`), using the manifest in `config/install.php`.
  `--dry-run` lists the steps. Every path and cut is checked before a layer
  changes anything, and a test prunes a copy of the kit and boots it.
- **Pint** for PHP formatting, **Rector** for automated upgrades and refactors.
- **Vite+** (Rolldown) for the frontend, with oxlint and oxfmt handling lint and
  format, Tailwind class sorting, and import sorting.
- **React Compiler** enabled via Babel — no manual `useMemo` and `useCallback`.
- `components.json` configured for the shadcn CLI (`base-nova` style), so
  `bunx shadcn@latest add ...` drops components straight into
  `resources/js/components/ui`.
- **Laravel Boost** MCP server (including browser log capture at
  `_boost/browser-logs`) plus per-domain skills and guidelines in `.ai/`, so AI
  agents get version-correct docs and this project's conventions. The skills
  `boost.json` lists ship: package skills (Laravel best practices, AI SDK,
  Fortify, Inertia+React, Wayfinder, Tailwind, Pennant, Socialite and more)
  plus the first-party packs in `.ai/skills`, mirrored into `.agents/`,
  `.claude/`, `.cursor/` and `.github/`. The workflow skills (`deepen`,
  `contract`, `triage-errors`, `outcome`) start on their own, and
  `.githooks/pre-commit` blocks a commit that breaks phpstan, tsc or a test
  that maps to the staged files (about 8s for a clean PHP commit, 1s docs
  only), and `.githooks/pre-push` runs `composer verify` (about 113s) unless the
  tip of every pushed ref has a tree that already passed (about 1s; stamp in
  `verified-tree` in the git directory). The git hooks are enforced for
  everyone; the skill routing is instruction only. The todo plan files
  keep themselves current: `.githooks/commit-msg` refuses a `feat` that changes
  `app/` or `resources/js/` without staging a `todo/*.status.json` (a `Todo: none`
  trailer opts out), and after a full green push gate `bin/recheck-todo` re-runs
  the status checks of the plans the push touched in the background on its own `testing_recheck` database and
  commits what changed as `chore(todo): recheck statuses`. The push does not wait
  for it, and that commit is status-only, so the next push skips the gate. The `require-contract` hook
  (`.claude/hooks/require-contract.sh`) stops a Claude Code session from editing
  a second `app/` file until `.work/feature_list.json` freezes criteria, and an
  `auditor` workflow (`.github/workflows/auditor.yml`, off until
  `AUDITOR_ENABLED` is set) grades each pull request against the criteria in its
  body. The auditor is advisory and never blocks. To switch on CI and the
  auditor: enable Actions, add the secret `CLAUDE_CODE_OAUTH_TOKEN`, set the
  repository variable `AUDITOR_ENABLED` to `true`, and give the pull request an
  `## Acceptance criteria` table (`wiki/decisions/ci-quality.md`).
- `AGENTS.md`, `CLAUDE.md` (the one line `@AGENTS.md`) and `opencode.json` ship
  configured. `boost.json` records which agents and skills are installed;
  `php artisan boost:install --guidelines --skills` regenerates them.
- `.ai/rules/` holds the committed, path-scoped project rules; `.ai/rules/index.md`
  maps globs to rule files, and Boost's `record-rule` tool adds to it.
- **A code knowledge graph** (Laravel Brain) wired into a post-commit hook, so AI agents answer
  structural questions from an index instead of reading dozens of files — see
  below.
- **gitleaks** scans every pull request, and the full history on a schedule, so
  a key committed once does not sit in the log unnoticed.
- **`composer audit`** and **`bun audit`** fail the build on a known
  vulnerability in a dependency, both halves of the stack.
- **Dead-code detection** (`composer test:dead-code`), **`composer-unused`**
  (`composer test:deps`) and **knip** (`composer test:knip`) keep unreachable
  PHP, unused Composer packages and orphaned frontend files from accumulating.
  Each records its accepted findings in one place — `phpstan-deadcode-baseline.neon`,
  `composer-unused.php`, `knip.json` — with a comment saying why, rather than
  being silenced by loosening the tool.
- **An autofix bot** — the `autofix` job in `ci.yml` runs the formatters on a pull request
  and commits the result back, so formatting never costs a review round. It is
  hard-skipped on forks; that guard is a security control, do not touch it.
- **Pail** for readable log tailing during development.
- `php artisan make:action` scaffolds an action; Essentials also ships its own
  Rector and Pint commands.
- **`php artisan app:make-resource <Name>`** scaffolds a whole resource from
  `stubs/resource/*.stub`: model, migration, factory, Data class, policy, action,
  form request, controller (`create`/`store` only), resource adapter, the Inertia
  create page, the route line, the permission entry, and four tests — model,
  action, controller and Data. It generates less than a full CRUD set on purpose,
  because everything it does generate passes `composer test` unedited, coverage
  gate included. `--dry-run`, `--force` and `--no-migration` are there when you
  need them.
- **`php artisan app:doctor`** answers the onboarding questions in one command:
  PHP version against `composer.json`, required extensions, a coverage driver,
  `.env` and `APP_KEY`, database reachability, pending migrations, `bun`,
  `node_modules`, the Vite manifest, stale generated TypeScript, and writable
  `storage`/`bootstrap/cache`. Every failure prints the command that fixes it.
  `--json` for scripts; exit code 1 if anything failed.
- **Demo data**: `php artisan db:seed --class=DemoSeeder` fills a local database
  with three organizations, 4 to 8 members each across the role templates,
  pending invitations, saved searches, AI credit, a support-access grant and
  waitlist entries, all built through the real actions so `audit:verify` still
  passes. It prints the sign-in emails (password `password`), creates no API
  tokens or webhook secrets, refuses in production, and refuses a second run
  until `DEMO_RESET=1` is set.

### Code knowledge graph

[Laravel Brain](https://github.com/laramint/laravel-brain) (`require-dev`,
already installed) indexes routes, controllers, models and relationships,
events, listeners, jobs, middleware, policies and DB operations per method. It is
rebuilt automatically after every commit by `.githooks/post-commit` (wired up by
`composer install`, nothing to run by hand). It exists to cut the tokens an AI
agent burns rediscovering structure. Its context exporter returns a budgeted
slice of a single request path:

```bash
php artisan brain:export-context --route=/settings/profile --budget=2000
```

That gives the route's middleware, call chain, complexity hotspots and queries in
a few hundred words, instead of opening the controller, form request, action and
model. There is also an interactive graph viewer at `/_laravel-brain` in dev.

`.ai/rules/general.md` tells every AI agent when to use it, so the routing costs
nothing until a query is actually run. It does not run as an MCP server on
purpose: an always-on MCP server re-sends its tool schemas every conversation
turn whether you use it or not, which is the opposite of the point. Setup details
are in [SETUP.md](SETUP.md).

### Agent and AI-native DX

Five pieces, each aimed at the same problem: an agent opening this repo for the
first time has no idea what is load-bearing, and the usual answer — a long
`CLAUDE.md` nobody maintains — goes stale in a week.

**One source for the agent guidelines.** `AGENTS.md` is generated from
`.ai/guidelines/*.blade.php` by `php artisan boost:install --guidelines
--skills`, which runs on every `composer update`, and `CLAUDE.md` is the one
line `@AGENTS.md`. `tests/Feature/Docs/GuidelinesAreCurrentTest.php` fails when
`AGENTS.md` drifts from its source or `CLAUDE.md` stops being that import, so
every agent reads one file. Edit the Blade source; never the output.

**A wiki with a blocking lint.** `wiki/**` holds the long explanations that do
not fit in a terse rule — how a thing works, why it is shaped that way, what was
rejected. Every page carries frontmatter listing the files it describes in
`code_refs`, and `php artisan wiki:lint` (`composer test:wiki`) fails the build
on five conditions, the sharp one being staleness: change a file a page cites
without updating the page and CI goes red. That makes documentation drift a test
failure rather than a good intention.

**A documentation worklist.** `php artisan wiki:audit` writes
`wiki/_meta/audit.json`: pages gone stale, application files no page mentions,
pages whose refs have all been deleted. `.githooks/post-commit` refreshes it
after every commit and `php artisan app:doctor` prints the counts. The
`/document` slash command (`.claude/commands/document.md`) reads that worklist,
rereads the code and rewrites the pages. No language model runs in CI: the
pipeline produces the worklist, a developer's machine writes the prose, so there
is no API key in the build and no per-push cost.

**Twelve first-party skill packs.** The ones in `.ai/skills`, such as
`resource-spine`, `org-access` and `testing-gates`, are procedures — do X,
then Y, in this order — loaded only when the domain is entered, and published
into `.claude/` and `.agents/` by the same
`boost:install` run. Three of them cover the places an agent reliably gets this kit
wrong: skipping the resource generator, writing a query with no organization
bound, and reaching for the wrong test command. The layering rule is in
[`wiki/index.md`](wiki/index.md) — rules are normative and terse, skills are
procedure, the wiki carries the reasoning, and a fact lives in exactly one of
them.

**Zero-key boot.** `tests/Feature/ZeroKeyBootTest.php` blanks every optional
third-party credential through the config layer and requests every page the
router knows about, guest and authenticated. A fresh clone with an empty `.env`
boots and renders; social login being off is a feature switched off, not a
stack trace. `app:doctor` reports the same split — required-and-missing is an
error, an absent credential is a feature listed as off and never changes the
exit code.

### AI layer

A product layer built on `laravel/ai`, living in `app/Ai/` and wired so the
tenancy, authorization and metering rules the rest of the kit enforces apply to
an agent too. It boots with zero keys: with no provider credential configured
every agent is answered by the fake gateway, so a fresh clone renders the AI
pages and runs the full suite without an account anywhere.

**Agents inherit the pipeline.** Every vertical implements `OrganizationScoped`
and runs four middleware in `app/Ai/Middleware` — a quota check, an untrusted
input fence, a topic filter, and an audit record. `tests/Unit/ArchTest.php` fails
the build when a new agent skips either interface, so the pipeline is inherited
rather than remembered. Agents pick a tier (`cheap`, `standard` or `smart`), never a
model name, and `config/ai.php` maps each tier to a provider and model.

**Tools ask the policy.** `app/Ai/Tools` reads through the resource registry —
`ListResourceRecords` and `ShowResourceRecord` read records,
`SearchKnowledge` searches the organization's documents and `RememberFact`
stores a fact for later, and every tool calls `authorizeFor()` before it answers, so an agent can reach
exactly what the person driving it can reach. Writes are never performed by an
agent: `ProposeAction` returns a single-use confirm token, and the write happens
when a human confirms it.

**Injection defence.** Customer text reaches a prompt fenced by
`UntrustedContent`, never inline, and the egress allowlist bounds what a tool may
fetch. The controls have tests that go red when the control is removed, not tests
that only assert the happy path.

**Knowledge.** A resource that implements `IndexesKnowledge` is embedded into the retrieval corpus on save and removed on delete. None of the shipped resources opt in, because they hold personal data. `php artisan ai:reindex {resource}` backfills one that does.

**Metered.** Every run writes an audit row with tokens and cost.
`php artisan ai:usage` and the organization usage page read the same action, and
quotas (per hour, per day, per month of spend) refuse a run before it costs
anything.

**Rendered as blocks.** Agents answer with typed blocks — text, markdown, table,
list, metric, form, confirm — rendered by React components, so an answer is a UI
rather than a wall of prose.

**Assistant.** `/assistant` lists a member's saved conversations and
`/assistant/new` starts one (routes `assistant.index`, `assistant.create`,
`assistant.show`, `assistant.store`). `SendAssistantMessage` runs one turn,
`AssistantConversations` is the only way to read a saved conversation and
scopes it to the member and organization, and a foreign id is a 404. Without
the `ai-assist-enabled` flag the whole area is a 404. Three routes
support it: `ai-block.store` streams an agent's answer to a prompt as one block per line,
`ai-proposal.store` turns a submitted form block into a confirm block
(`CreateConfirmToken`), and `ai-confirm.store` runs the write once the person
approves it (`ConsumeConfirmToken`). `StreamBlocks` turns an agent's output into
blocks so the model's own text never reaches the browser, `AssistantBlocks`
lifts only the confirmation blocks out of a turn's tool results, and
`DebitAiCredits` charges the organization for the turn.

**Dashboard briefing.** The `DashboardBriefing` agent writes a short summary
from an organization's own counts and caches it for a configured time. It runs
only with `ai-briefing-enabled` on, and no page renders it yet.

**Draft with AI.** A form field can offer a "Draft with AI" button
(`resources/js/components/ai/ai-draft-button.tsx`). It posts to `POST /ai/draft` (route `ai-draft.store`), where `DraftFieldText` runs the `FieldDrafter` agent through the same quota,
audit and credit pipeline as every other agent. The field must be registered in
`DraftableFields`, the user must pass its ability, and the `ai-assist-enabled`
flag must be on; otherwise the answer is a 404 and the button does not render.
The admin announcement message is the first field wired.

**Kill switch and budget holds.** The `ai_kill_switch` platform setting turns the AI layer off for every organization: `EnforceQuota` refuses each run with a blocked audit row before any provider call, `AiAvailability::killed()` hides the assistant and the AI fields, and the MCP tools refuse too. A run that passes first holds an estimate of its cost, `ReserveAiCredits`, behind a lock on the organization row, so concurrent runs cannot jointly overshoot the month's budget (the check is spend plus held plus the new estimate). `RecordAudit` settles the hold with the real charge through `SettleAiReservation`, and a run that throws releases it. The `ai:release-stale-reservations` command, scheduled every five minutes, releases holds past their expiry. The estimate and its lifetime are the `quotas.reservation_micros` and `quotas.reservation_ttl_minutes` keys in `config/ai.php`. The holds live in the `ai_credit_reservations` table, and the credit ledger still records real charges only. With billing on, `AiQuota` also refuses a run whose estimate the balance cannot cover.

**MCP.** `app/Mcp` exposes four tools (`AppInfo`, `ListRecords`, `ShowRecord`, `ProposeChange`),
two prompts (`InspectRecord`, `SummarizeResource`) and one resource
(`ResourceCatalog`) over the Model Context Protocol for a local client. The
tools delegate to the AI tools rather than reimplementing their checks. It ships disabled in `.mcp.json`.

**Proposals inbox.** Every proposal an agent or a form block raises waits as a confirm token, and the inbox at `ai-proposal.index` lists them, filtered by status (pending, confirmed or expired, derived from the token's own columns). A member sees the proposals addressed to them; an owner or admin with `ai.view` sees the organization's, through `AiConfirmTokenPolicy::viewAll`. `ai-proposal.show` opens one proposal and links it to the audit rows of the agent run that raised it. The run id comes from `CurrentAiRun`, which `RecordAudit` binds for the run and `CreateConfirmToken` stores in the new `run_id` column of `ai_confirm_tokens`; a proposal from a form block has none. The inbox only reads: confirming is still the existing `ai-confirm.store` route, and only the addressee can use it. A proposal of another organization is a 404. No new config key or Action class was added.
**Remote MCP endpoint.** With `AI_MCP_REMOTE` on (default off, `config/ai.php`), `routes/ai.php` also serves the same server at `POST /mcp` to API tokens. A token needs the new `mcp:use` ability, is pinned to its own organization, passes the organization's IP allowlist, and is logged and rate-limited like `/api/v1`; `ValidateMcpOrigin` refuses a browser origin other than the app. The tools show only the resources whose `read:<key>` the token holds, writes stay propose-only, and the platform AI kill switch refuses calls.

The long version, one page per piece, starts at
[`wiki/domains/ai-layer-overview.md`](wiki/domains/ai-layer-overview.md).

### Better defaults

Courtesy of [Essentials](https://github.com/nunomaduro/essentials), on by
default: strict models (no lazy loading, no silent attribute discards),
automatic eager loading, immutable dates, unguarded models, aggressive
prefetching, destructive command prohibition in production, forced HTTPS
outside local, a default password for factories, blocked stray HTTP requests,
and faked sleep in tests.

### Runtime

PostgreSQL (`DB_CONNECTION=pgsql` in `.env.example`), database sessions, database
queue, database cache, and the log mailer out of the box. SQLite stays a
fallback for a machine with no Postgres: uncomment the SQLite pair in `.env`
and lose only vector search. Swap any driver through `.env`. Inertia history encryption is one flag away
(`INERTIA_ENCRYPT_HISTORY=true`).

Configuration lives in `config/`, one file per concern. Beyond Laravel's
defaults, `activitylog` configures the audit log package, `filesystems` the
disks (including `temp-uploads` for quarantined uploads), `fortify` the
sign-in features, `mail` the mailer, `organizations` the tenant resolver and
`site` the blog, changelog, features and docs sources.

### Commands

Blocking gates — these run on every pull request, and all of them have to be
green:

| Command                   | What it does                                                           |
| ------------------------- | ---------------------------------------------------------------------- |
| `composer test`           | Lint, type coverage, PHPStan, and the test suite at `--exactly=100.0`. |
| `composer test:a11y`      | axe-core at level 3 over every page the kit ships.                     |
| `composer test:audit`     | `composer audit` plus `bun audit`.                                     |
| `composer test:dead-code` | PHPStan's dead-code rules over `app/`.                                 |
| `composer test:deps`      | `composer-unused` — Composer packages nothing requires.                |
| `composer test:knip`      | knip — unused frontend files, exports and dependencies.                |
| `composer test:js`        | Vitest unit tests under `resources/js`. Runs `bun run test:js`.        |
| `composer test:strict`   | PHPStan strict-rules, deprecation, ShipMonk and the in-house cognitive-complexity rule. |
| `composer complexity:report` | The most complex functions under `app/`, with their limit. `-- --top=N --json [path ...]`. Exits 0 on success, 2 on a bad argument. |
| `composer test:wiki`      | `php artisan wiki:lint` — the wiki rules, all five blocking.           |
| `composer test:migrations` | `bin/check-migrations`: every migration up, down and up again on SQLite, PostgreSQL and MySQL. Skips MySQL when no server answers. |
| `composer verify`         | `test`, `test:migrations`, `test:dead-code`, `test:deps`, `test:knip`, `test:js`, `test:wiki`, `test:audit` and the copy-paste report, in one run. |
| `composer test:ai`        | Only the AI layer's tests and the architecture rules. The loop while editing `app/Ai`. |

Scheduled — these report, they never block:

| Command                | What it does                                                                                       |
| ---------------------- | -------------------------------------------------------------------------------------------------- |
| `composer test:sqlite` | The full suite against SQLite instead of PostgreSQL, minus the vector-search tests. Runs nightly. |
| `composer test:mutate` | Mutation score over `app/`. Runs weekly.                                                           |
| `composer test:prune`  | Prunes three copies with `starter:install` and checks each still works. About a minute; `bin/prune-check` runs it after a push that changes the install manifest. |
| `composer test:evals`  | Grades the shipped agents against a real provider. Weekly and on request; skips itself with no key set. |
| `composer sbom`        | Write `sbom.json` (CycloneDX). Attached to each release.                                           |
| `composer screenshots` | Retake the README screenshots into `docs/images`. Weekly; opens a pull request when they change.   |

Local loops:

| Command                                        | What it does                                                                  |
| ---------------------------------------------- | ----------------------------------------------------------------------------- |
| `composer setup`                               | Install, key, migrate, build. One shot from a fresh clone.                    |
| `composer dev`                                 | Server, queue worker, log tail, and Vite together.                            |
| `composer test:fast`                           | Parallel, compact, stops at the first failure. The one to run while working.  |
| `composer test:dirty`                          | Only the tests covering files you have edited.                                |
| `composer test:status [files]`                 | Re-run every check in `todo/*.status.json` and record the result; exits 1 when a passing one stopped holding. Slow: pass files to narrow it, or `-- --only=<id> <file>` to re-run one phase of one plan. |
| `composer test:tia-seed`                       | Record the impact map `test:dirty` reads. Needs a coverage driver.            |
| `composer lint`                                | Rector, Pint, and the frontend formatter, applying fixes.                     |
| `composer update:requirements`                 | Bump PHP and JS dependencies to latest.                                       |
| `composer typescript:generate`                 | Rewrite `resources/js/types/generated.d.ts` from the `#[TypeScript]` classes. |
| `php artisan app:make-resource <Name>`         | Scaffold a model and everything around it, tests included.                    |
| `php artisan app:make-onboarding-step <Name>`  | Scaffold an onboarding step the registry picks up.                            |
| `php artisan app:doctor`                       | Check that this machine can run, test and build the app.                      |
| `php artisan starter:install`                  | Run once after install: set the organization resolver (`--tenancy`), drop the AI layer (`--no-ai`) or billing (`--no-billing`); `--dry-run` lists the steps. |
| `php artisan ai:install`                       | Install the `vector` extension. A no-op away from PostgreSQL.                 |
| `php artisan resource:cache`                   | Cache the resource registry for production.                                   |
| `php artisan resource:clear`                   | Undo `resource:cache`.                                                        |
| `php artisan app:sync-permissions`             | Write the permission catalog to the database.                                 |
| `php artisan app:expire-feature-overrides`     | Drop feature overrides whose expiry has passed.                               |
| `php artisan uploads:prune`                    | Delete expired temp uploads, bytes and rows, across every organization.       |
| `php artisan tokens:prune`                     | Delete API tokens revoked or expired past the retention window, everywhere.   |
| `php artisan api:prune-logs`                   | Delete API usage log rows older than the retention window, everywhere.        |
| `php artisan api:report-risk`                  | Mail active platform admins the API tokens worth a look; scheduled daily at 07:00. |
| `php artisan api:prune-idempotency-keys`       | Delete API idempotency keys past their expiry, everywhere.                    |
| `php artisan audit:prune`                      | Delete audit log entries older than the retention window, everywhere.         |
| `php artisan audit:verify`                     | Check the audit log hash chains; `--organization=<id or platform>` narrows it. |
| `php artisan gdpr:export <user>`               | Queue a personal-data export for a user, by id or email.                      |
| `php artisan organizations:prune-exports`      | Expire organization data exports past their window and delete their files.    |
| `php artisan domains:recheck`                  | Recheck the TXT record of every verified domain and drop the ones that lost it. |
| `php artisan billing:sync-seats`               | Reconcile the billed seat quantity of every subscribed organization, daily.    |
| `php artisan billing:auto-top-up`              | Buy the credit pack of every organization whose AI balance is low and that agreed to it, every five minutes. |
| `php artisan billing:report-usage`             | Report the metered usage of every subscribed organization to Stripe, hourly.   |
| `php artisan billing:snapshot-revenue`         | Write today's platform revenue snapshot (MRR and its movement), daily at 00:10. |
| `php artisan gdpr:purge`                       | Hard-delete anonymised accounts past the retention window.                    |
| `php artisan organizations:purge-archived`     | Force-delete organizations archived past the retention window, files first.   |
| `php artisan impersonation:end-stale`          | Close impersonation logs whose session expired before the admin stopped.      |
| `php artisan ai:release-stale-reservations`    | Release AI budget holds past their expiry. Scheduled every five minutes.      |
| `php artisan brand:preview <primary> <accent>` | Print the palette two brand hexes derive, with every measured contrast ratio. |
| `php artisan wiki:lint`                        | The five wiki rules. What `composer test:wiki` runs.                          |
| `php artisan wiki:audit`                       | Rewrite `wiki/_meta/audit.json`, the worklist `/document` reads.              |
| `php artisan agents:context`                   | Write the nested `AGENTS.md` files from `.ai/rules/index.md`; `--check` fails on drift. |
| `bun run knip:fix`                             | Apply knip's removals instead of only reporting them.                         |
| `bun run types`                                | Type-check the front end with `tsc --noEmit`, no build.                       |
| `bun run test:dupes`                           | Report copy-pasted front-end code with jscpd. Advisory, not a gate.           |

CI runs all of the blocking gates on every push and pull request against `main`,
with Composer, Bun, Playwright, Rector, and PHPStan caches warm.

## Releases

Commits follow [Conventional Commits](https://www.conventionalcommits.org)
(`feat:`, `fix:`, `docs:`, `refactor:`, `test:`, `ci:`, `chore:`, and `!` or a
`BREAKING CHANGE:` footer for a breaking change). The `.githooks/commit-msg`
hook, wired up by `composer install`, rejects anything else before it reaches a
branch.

`release-please` reads those prefixes on every push to `main` and keeps a
release pull request open with the next version and the generated `CHANGELOG.md`
entry. Merging it tags the release. `feat:` bumps the minor, `fix:` the patch, a
breaking change the major — while the version is below 1.0.0 a breaking change
bumps the minor instead.

Each published release gets a CycloneDX SBOM (`sbom.json`) built from the lock
file and uploaded as a release asset, so a consumer can answer "does this ship
the vulnerable version of X" without cloning the repo.

## Not included

What the kit leaves out, in three lists: non-goals that will not ship, recipes the wiki tells you how to add, and layers that ship but can be switched off or removed.

Billing, a write API and a media library left these lists and shipped, each in a narrow form: Stripe billing with seat limits and AI credits (a grant per plan period plus Checkout credit packs), writes at `/api/v1` for organization invitations only, and scanned uploads. Localization, custom domains, the role builder, email-domain join, the admin panel, the read API, generated API docs, trials and Stripe Tax shipped too, as did a public pricing page, Microsoft sign-in and a cookie consent banner. Those three are narrow: prices come from config and not from Stripe, there is no SAML or OIDC flow, and consent is one yes or no with no categories. Existing accounts are not asked to accept a new version of the terms.

#### Non-goals

Decided against: these will not ship, for the reason given.

Tenancy, access and the admin area:

| Skipped                                            | Why                                                                                                                                     |
| -------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| Cross-organization invitations                     | Marketplace-shaped rather than universal. Email-domain join and access requests shipped; an invitation from outside the organization did not. |
| Device fingerprinting                              | Privacy-hostile, and in practice it serves marketing attribution rather than authentication.                                            |
| Per-person activity tracking                       | It needs a log of every page a person opens.                                                                                            |
| Filament                                           | The admin area already covers platform operations on the same Inertia stack. A second UI framework would double the component layer to maintain. |

The CI work left these out:

| Skipped                          | Why                                                                                                                       |
| -------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| Test sharding across runners     | The suite runs in parallel in a couple of minutes. Sharding buys nothing until it does not.                               |
| Lighthouse scores                | Scores swing with the runner, so the gate would be flaky and get ignored. axe-core, `bin/bundle-budget` and `tests/Feature/ListQueryBudgetTest.php` cover the parts that are deterministic. |
| `composer-require-checker`       | Overlaps `composer-unused` from the other direction and is noisy against a framework that resolves a lot at runtime.      |
| envy (`.env` drift)              | One `.env.example` and `app:doctor` already catch a missing key, and the check fires on every unrelated config change.    |

The agent and documentation work left these out:

| Skipped                                   | Why                                                                                                                                                                                                     |
| ----------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A `setup` script in `bin`, Sail, a devcontainer | A third way to start the app that has to be kept in step with the other two. `composer setup` handles a fresh clone and `php artisan dev` runs the daily loop; both are already tested by `app:doctor`. |
| A Scout-indexed, searchable wiki          | Forces the search-driver decision the resource spine deliberately does not make, for a corpus of a few dozen files that `rg` reads in milliseconds.                                                     |
| A language model anywhere in the pipeline | `/document` runs on a developer's machine. Putting it in CI means an API key in the build, a cost on every push, and a non-deterministic gate.                                                          |

The interface, mail and reports work left these out:

| Skipped | Why |
| ------- | --- |
| Tabs | No screen has alternative views of one thing. Settings navigates by route, and tabs on a settings form would hide unsaved fields and errors. Add them with `bunx shadcn add tabs` when a screen needs them. |
| Kanban board | No model has stages people move records between. Invitation, membership and export statuses change through actions with rules, not by dragging. |
| Virtual list | Lists are paginated on the server. The one unbounded list, import failures, is capped. |
| Resizable panels | No screen has two panes that trade width. The detail drawer is an overlay and table columns have their own resizer. |
| Rich text editor | No text a person writes is stored and rendered as HTML. Announcements take inline Markdown instead, rendered by `RenderInlineMarkdown`. |
| Model state machine package | No model has four or more states with branches or a way back, and a state-class cast would be a second pattern next to string columns cast to backed enums. |
| Tags | No model has tags and no screen would edit them. |
| Pixel-diff gate | A blocking screenshot test would flake across macOS and Linux text rendering. `screenshots.yml` retakes the stable pages weekly and opens a pull request instead. |
| Horizon | It works only with Redis queues. The kit runs on the database queue, and `/health` and `app:doctor` already check that a worker runs. |
| Per-organization mail | Declined by the owner. Mail is sent from one platform configuration. |
| Support tickets | Declined by the owner. A help desk is a product surface of its own; use a hosted one. |
| `react-colorful` | The brand colour field uses the native colour input, which brings a picker, keyboard support and an eyedropper without a package. |
| `maatwebsite/excel` | It builds the whole workbook in memory. `openspout/openspout` streams rows, which the import and export promise. |
| Chromium PDF | It needs Node and Chromium on every server. The revenue PDF uses the pure-PHP dompdf driver, so it has tables and no charts. |

The AI layer left these out:

| Skipped                                              | Why                                                                                                                                                      |
| ---------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A full chat product                                  | The assistant ships with saved per-member conversations, but not sharing, moderation or a team inbox. Those are a product, not a layer. |
| Images, speech, transcription, provider file storage | The SDK supports all four. None of them has a place in this kit yet, and each drags in storage, moderation and a second provider account.                |
| Reranking                                            | Useful once retrieval is tuned against a real corpus. There is no corpus here to tune against.                                                           |
| Provider-hosted vector stores                        | pgvector in the application's own database keeps the corpus inside the tenancy boundary the rest of the kit enforces. A hosted store moves it outside.   |

The resource spine was cut back because the pattern pays off with several consumers reading one adapter, and this kit has none yet:

| Skipped                                              | Why                                                                                                                                                                                                                                                                            |
| ---------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Scout and a search driver                            | Scout forces a driver decision (Meilisearch, Typesense, database) a starter should not make for you. The `search` endpoint the UX layer shipped uses Postgres full-text prefix matching, a substring `like` on other drivers, and is still driver-free, so the decision is deferred rather than made.                                     |
| `visibleTo()` / `scopeFilter()` / `find()`           | These exist to make search results safe. Policies already answer that question, and duplicating the rule in an adapter is two places to get it wrong. The list kit scopes at the query level and lets the policy answer the rest, so there is still no third copy of the rule. |
| `actions()` / `actionSchemas()`                      | Only useful to an AI assistant layer, and the AI layer answered it explicitly instead: `app/Ai/ConfirmableActions.php` lists the writes an agent may propose, by hand.                                                                                                         |
| `ApiExposable` / `ApiWritable` contracts                | The REST surface itself shipped: reads for every registered resource and writes for invitations, through `ResourceContract` and `WritableResource` with `read:<key>` and `write:<key>` token abilities. What stayed out is a second pair of contracts, a wider ability catalog and writes for every resource; add a `WritableResource` per model that needs one. |
| Resource loom (spec generator, archetypes, codemods) | A real package, but it assumes a tenant kit, a resource kit and a branding kit underneath. Adopting it means inheriting four packages.                                                                                                                                         |
| AI presentation manifest and drafter                 | Only meaningful once the loom generator is in.                                                                                                                                                                                                                                 |
| Cheatsheet parity CI                                 | Machinery for a package that is not here.                                                                                                                                                                                                                                      |
| Motion layer (`useLoomMotion`, `<CountUp>`)          | The package version stayed out. What shipped is `resources/js/lib/motion.ts`, a token module the components read, returning zero under `prefers-reduced-motion`.                                                                                                               |
| Guard G6 (precognition on form routes)               | Shipped as a test rather than a convention guard: `tests/Feature/PrecognitionParityTest.php` walks the router instead of the filesystem.                                                                                                                                       |

`todo/specs/` holds a draft spec for a theming system. It is a design note, not shipped code.

#### Recipes

Not in the kit, but the wiki has a written path to add each one.

| Recipe | Wiki section | What ships today, and what the recipe adds |
| ------ | ------------ | ------------------------------------------ |
| On-demand TLS for custom domains | wiki/operations/custom-domains.md#certificates | The host resolver and the ask endpoint ship (`GET /.well-known/starter-domain-check` in `routes/web.php`). Issuing certificates is the deploy target's job; the recipe adds a Caddy setup and notes for Forge and Laravel Cloud. |
| Brokered SSO driver | wiki/domains/auth-drivers.md#brokered-sso-driver | Password, passkey, magic link and Google, GitHub or Microsoft sign-in ship. No SAML or OIDC flow and no driver interface ship; the recipe adds a sign-in flow through a broker such as WorkOS. |
| Tax beyond Stripe Tax | wiki/operations/ops-billing.md#tax-beyond-stripe-tax | Stripe Tax at Checkout ships behind a switch. The recipe covers tax-exempt customers, reverse-charge wording, manual tax rates and showing tax IDs in the app. |
| Backups | wiki/operations/hosting.md#backups | The kit ships no backup job. The recipe lists what to back up and how to drill a restore. |

#### Optional layers

Ships in the kit. You can switch each one off or remove it at install.

| Layer | Switch | What it does |
| ----- | ------ | ------------ |
| AI layer | `--no-ai` | `php artisan starter:install --no-ai` removes the layer, AI credits included. |
| Billing | `--no-billing` | `php artisan starter:install --no-billing` removes Stripe billing, AI credit packs included. Billing stays off until `STRIPE_SECRET` is set. |
| Stripe Tax | `BILLING_TAX_ENABLED` | Off by default. `true` turns on tax calculation and tax ID collection at Checkout. Part of Billing. |
| Trials | `trial_days` | A plan key in `config/billing.php`; Pro reads `BILLING_PRO_TRIAL_DAYS`. Blank means no trial. Part of Billing. |
| Row-level security | `DB_RLS` | Off by default. On PostgreSQL the policies exist either way. With the switch on, you connect the app as a role that does not own the tables; `app:doctor` checks it. |
| API docs | `API_DOCS_ENABLED` | On by default: served at `/docs/api` to signed-in users. `false` answers 404. |
