---
title: Contextual help drawer
status: current
supersedes: []
code_refs:
    - app/Actions/ResolveHelpTopic.php
    - app/Actions/RenderDocPage.php
    - app/Http/Controllers/HelpController.php
    - app/Http/Controllers/DocController.php
    - app/Http/Middleware/HandleInertiaRequests.php
    - app/Data/HelpTopicData.php
    - app/Data/RenderedDocPageData.php
    - config/site.php
    - todo/specs/adonis-adoption.md
    - routes/web.php
    - resources/js/components/help-drawer.tsx
    - resources/js/components/doc-prose.tsx
    - resources/js/components/app-sidebar-header.tsx
    - tests/Feature/HelpDrawerTest.php
    - tests/Unit/Actions/ResolveHelpTopicTest.php
updated: 2026-12-22
---

# Contextual help drawer

A help button in the app header opens a side drawer showing the public developer
docs page that explains the current screen. There is no second content source:
the drawer reads the same `/docs` pages the public site serves.

## Pieces

- **Mapping.** `ResolveHelpTopic` takes the current route name and returns the
  entry in `config('site.help_topics')` with the exact name, or the longest
  name that is a prefix on a dot boundary (so `organization-member.edit` falls to
  `organization-member`). No match returns null.
- **Shared prop.** `HandleInertiaRequests` sets `helpTopic` for signed-in users.
  The trigger is hidden when it is null.
- **Rendering.** `RenderDocPage` is the load, rewrite-links and render sequence
  extracted from `DocController::show`, which now calls it; the public page
  behaves as before.
- **Endpoint.** `help.show` (`GET help/{section}/{page}`, auth group) returns the
  rendered page as JSON through `HelpController`. An unknown or superseded page
  is a 404; the lookup is the docs loader, never a path built from input.
- **Frontend.** `help-drawer.tsx` is a `Sheet` that fetches with `useHttp`, shows
  a skeleton while loading, takes its durations from `lib/motion.ts`, renders
  `doc-prose.tsx` (lifted from the public docs page so both share the styling),
  and links to the full page. The trigger has an `aria-label`.

## Why it reads the public docs

The task is marked "shrunk" in `todo/specs/adonis-adoption.md` (T20): because the
public docs already existed, it needed no content source, renderer, link rewriter
or config file of its own, only a route-to-page mapping in `config/site.php` and
the extraction above. One renderer means one place to fix a typo.

`tests/Unit/Actions/ResolveHelpTopicTest.php` checks that every `help_topics` entry
points at a page the docs serve, so a mapping to a missing page fails the build;
`tests/Feature/HelpDrawerTest.php` covers the JSON endpoint, the 404s and the shared prop.
