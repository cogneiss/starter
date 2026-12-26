---
title: UX convention tests (no hex, no hard-coded duration)
status: current
supersedes: []
code_refs:
    - tests/Unit/Conventions/UxTokenConventionTest.php
    - config/conventions.php
    - resources/js/lib/motion.ts
    - resources/js/app.tsx
    - resources/js/components/text-link.tsx
    - .ai/rules/ux.md
    - todo/specs/adonis-adoption.md
    - bin/tamper-guard
    - resources/js/pages/welcome.tsx
updated: 2026-12-26
---

# UX convention tests

`.ai/rules/ux.md` says colours come from brand tokens and durations from
`resources/js/lib/motion.ts`. A rule nobody checks drifts, so
`tests/Unit/Conventions/UxTokenConventionTest.php` fails the build when app code
breaks it. A hard-coded duration also defeats reduced motion, which can only zero
a duration it knows about.

## What it scans

Every `.ts` and `.tsx` file under `resources/js`, minus generated Wayfinder and
route output (`actions`, `routes`, `wayfinder`) and `.d.ts` and test files. It
asserts the scan found more than 50 files, so a broken path cannot pass by
scanning nothing. Comments are blanked first (line numbers survive), so a hex in
a comment is ignored; a `//` counts only at the start of a line or after
whitespace, so the one in `https://` is kept.

## What it flags

- a hex colour: `#rgb`, `#rrggbb` or `#rrggbbaa`
- a Tailwind `duration-N`, `duration-[...]`, `delay-N` or `delay-[...]`
- a string literal such as `'200ms'` or `"1.5s"`
- a `duration:` key with a numeric value (`Infinity` is fine)
- `setTimeout` or `setInterval` whose delay is a non-zero numeric literal, found
  across lines

Each pattern has a fixture-string case in the test, and a problem is reported as
`path:line: kind`.

## Exemptions

`ux_token_exemptions` in `config/conventions.php` maps a path (or a directory) to
the reason it is allowed: `resources/js/lib/motion.ts` (it defines the named
durations), `resources/js/components/ui` (vendored shadcn primitives) and
`resources/js/pages/welcome.tsx` (the stock splash page). A second test checks
every exemption still exists and carries a reason of at least 15 characters, so
a stale entry cannot linger.

## What it cost to turn on

The first run found app-owned hits, which were fixed rather than exempted: the
progress colour in `resources/js/app.tsx` became `var(--primary)`, and
`duration-300` was removed from several links, `resources/js/components/text-link.tsx`
among them
(`todo/specs/adonis-adoption.md`, T07). Adding an exemption edits a gate, so
`bin/tamper-guard` asks for a `Gate-Change:` trailer.
