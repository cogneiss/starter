---
title: Pages
status: current
supersedes: []
code_refs:
    - routes/web.php
    - app/Http/Controllers/BlogController.php
    - app/Http/Controllers/ChangelogController.php
    - app/Http/Controllers/SitemapController.php
    - app/Http/Controllers/PricingController.php
    - app/Http/Controllers/HomeController.php
    - app/Http/Controllers/FeatureController.php
    - app/Http/Controllers/DocController.php
    - app/Actions/ParseFrontMatter.php
    - app/Actions/LoadFeatureSections.php
    - app/Actions/LoadDocPages.php
    - app/Actions/RewriteDocLinks.php
    - app/Actions/LoadBlogPosts.php
    - app/Actions/RenderMarkdown.php
    - resources/js/components/seo.tsx
    - config/site.php
    - config/inertia.php
    - app/Http/Middleware/HandleInertiaRequests.php
    - resources/js/pages/welcome.tsx
    - resources/js/app.tsx
    - vite.config.ts
    - resources/js/pages/assistant/index.tsx
    - resources/js/pages/dashboard.tsx
    - resources/js/components/activity-chart.tsx
    - resources/js/pages/value-gallery.tsx
    - resources/js/pages/organization/ai-usage.tsx
    - app/Support/Blog/BlogPost.php
    - app/Http/Controllers/DashboardController.php
    - app/Http/Controllers/LegalPageController.php
    - app/Actions/LoadLegalPage.php
    - app/Data/LegalPageData.php
    - app/Enums/LegalDocument.php
    - app/Support/Legal/LegalPage.php
updated: 2026-12-26
---

# Pages

What ships rendered, and nothing more:

- `/` — the public landing page (`resources/js/pages/welcome.tsx`), named route
  `home`, served by `App\Http\Controllers\HomeController`, which passes the
  feature groups and the first docs pages of each section.
- `/features`, `/features/{slug}`, `/docs` and `/docs/{section}/{page}` — the
  feature pages and developer docs, rendered from markdown already in the
  repository. `App\Actions\LoadFeatureSections` makes one page per `###`
  heading of `FEATURES.md` (and per `##` heading without one);
  `App\Actions\LoadDocPages` loads every `wiki/<section>/<page>.md` except
  `_meta` and superseded pages, plus `SETUP.md` as `getting-started/setup`.
  Front matter comes from `App\Actions\ParseFrontMatter`, shared with the blog.
  `App\Actions\RewriteDocLinks` turns wikilinks and relative `.md` links into
  site links (other repository files link to GitHub, dead targets become plain
  text) before `RenderMarkdown` runs. `FeatureController` and `DocController`
  match the slug against the loaded pages, never against a path, and a duplicate
  slug throws. Nothing is cached: each request parses the files.
- `/blog`, `/blog/{slug}` and `/changelog` — the public site beside the welcome
  page. A post is a Markdown file in `content/blog/` with `title`, `description`
  and `date` front matter (`author` and `draft` optional), read by
  `App\Actions\LoadBlogPosts`, which builds one `App\Support\Blog\BlogPost`
  (slug, title, description, date, draft, author, body) per file; drafts show everywhere except production. The
  slug is matched against the loaded posts and constrained to `[a-z0-9-]+`, so
  it never becomes a path. `/changelog` renders the repository's `CHANGELOG.md`.
  Both go through `App\Actions\RenderMarkdown`, which escapes raw HTML and drops
  unsafe links. There is no admin screen; it is left out on purpose. The pricing
  page at `/pricing` exists only while billing is on and is described in
  [[domains/billing-plans]]; the sitemap and the nav link follow the same flag.
- `/sitemap.xml` lists the home page, blog index, every visible post, the
  changelog, the features and docs pages, and nothing behind a sign-in. `/robots.txt` is a route (not a static
  file) so its `Sitemap:` line carries the application's absolute URL.
- The `Seo` component (`resources/js/components/seo.tsx`) sets description,
  canonical URL, Open Graph and Twitter tags through Inertia's `Head` on the
  welcome, blog and changelog pages. The canonical URL is the shared `appUrl`
  plus the path without its query string. The tags reach the first HTML response
  only when SSR is switched on (`INERTIA_SSR_ENABLED=true` in `config/inertia.php`,
  guests only per `app/Http/Middleware/HandleInertiaRequests.php`) and a render
  service is running, from a bundle built by `bun run build:ssr` that
  `vendor/inertiajs/inertia-laravel` looks for under `bootstrap/ssr/`.
  Otherwise the client adds them on render.
  There is no separate server entry: `resources/js/app.tsx` is the only one, and
  `@inertiajs/vite` in `vite.config.ts` supplies the SSR bootstrap.
- `/dashboard` — behind `auth`, `verified`, `organization`, `two-factor` and `onboarded`
  (`resources/js/pages/dashboard.tsx`, fed by `App\Http\Controllers\DashboardController`, which declares its `AppLayout` and
  breadcrumbs through `Dashboard.layout` rather than wrapping its markup). It renders server-supplied count widgets,
  a deferred API-requests-per-day chart (`resources/js/components/activity-chart.tsx`,
  a skeleton until the data arrives; the page reads the `activity` prop through `Deferred`, drawn with recharts) and, until it is finished or dismissed, the activation checklist
  ([[domains/ux-onboarding]]). The controller keeps a map of widgets to the
  ability each needs (`members.view` for members, `members.invite` for pending
  invitations) and gathers a widget's count only when the user holds it, so a
  widget they may not see is absent from the props. The chart data is
  `SummarizeApiUsage` over the last 30 days, sent as a deferred prop. Outside an
  organization context the controller throws.
- `/csrf-token` and `/.well-known/passkey-endpoints` have no page: the first is an
  empty response, the second a JSON pointer to the passkey settings screen.
- The auth and settings screens listed in [[features/authentication]] and
  [[features/account-settings]].
- The organization screens in [[features/organizations]], including
  `/settings/organization/ai-usage`
  (`resources/js/pages/organization/ai-usage.tsx`), which renders AI spend
  through the same block components an agent answers with
  ([[domains/ai-blocks]]) rather than a hand-built table.
- `/assistant`, `/assistant/new` and `/assistant/{conversation}`: a member's
  saved conversations with the assistant (`resources/js/pages/assistant/index.tsx`
  and `show.tsx`). They sit in the same signed-in stack as the dashboard, and
  `AssistantController` answers 404 for the whole area when the `AiAssistEnabled`
  feature is off for the organization ([[domains/ai-assistant]]).
- `/onboarding` — the activation checklist a new owner meets before the rest of
  the application (`resources/js/pages/onboarding/show.tsx`,
  [[domains/ux-onboarding]]).
- `/settings/imports/*` — pick an import, download its template, upload a file,
  watch the batch, retry the failed rows (`resources/js/pages/import`,
  [[domains/ux-import-and-uploads]]).
- `/settings/notifications` — which notifications reach which channel
  (`resources/js/pages/user-notification-preference/edit.tsx`,
  [[domains/ux-realtime-notifications]]).
- `/_value-gallery` and `/_block-gallery` — every semantic value component and
  every AI block rendered with content and without, outside production only
  (`resources/js/pages/value-gallery.tsx`,
  `resources/js/pages/block-gallery.tsx`, see [[features/interface]] and
  [[domains/ai-blocks]]).
- `resources/js/pages/error.tsx` is not routed. Inertia renders it for a thrown
  status, so a 403, 404 or 500 is a page in the application's own shell rather
  than a framework default ([[domains/ux-primitives]]).
- Announcement banners render on every in-app page through the app shell, from
  the shared `announcements` prop; `/admin/announcements/create` and
  `/admin/announcements/{announcement}/edit` are the admin form
  ([[operations/ops-admin-area]]).
- `/admin` — a super-admin control plane on the same list kit as the tenant
  screens, gated so a refusal is a 404 rather than a 403
  ([[operations/ops-admin-area]]).

Everything else is yours to build. A starter kit that ships a settings page for a
product it cannot know about leaves you deleting code before writing any.

Page components live in `resources/js/pages`, one directory per resource, and
routing stays server-side through `Inertia::render` in `routes/web.php` and the
controllers ([[domains/http-layer]]).

## Added since

`legal.show` serves `content/legal/terms.md` and `privacy.md` through `LoadLegalPage`
(`app/Http/Controllers/LegalPageController.php`). Each file keeps a quoted `version`
in its front matter, and a missing file or version throws instead of being skipped,
because an acceptance row names that version. Both pages are in the sitemap and the
footer. The two documents are the cases of `app/Enums/LegalDocument.php`, so any
other address is a 404. A loaded file is an `app/Support/Legal/LegalPage.php`,
and the page receives it rendered as `app/Data/LegalPageData.php`.

`DocController::show` now delegates to the `RenderDocPage` action, the same one
the in-app help drawer calls, and `config/site.php` carries the `help_topics`
map from route names to docs pages ([[domains/ux-help-drawer]]).
`HandleInertiaRequests` shares `helpTopic`, and the register page shows the signup
mode ([[operations/ops-signup-modes]]).
