---
title: Stale-path lint for agent docs
status: current
supersedes: []
code_refs:
    - tests/Feature/AgentDocPathsTest.php
    - tests/Feature/FeaturesPathsTest.php
    - tests/Pest.php
    - composer.json
    - todo/specs/adonis-adoption.md
    - FEATURES.md
updated: 2026-12-22
---

# Stale-path lint for agent docs

Agent rules and skills cite files, artisan commands and composer scripts. When
one is renamed, the doc keeps pointing at nothing and an agent follows it. The
lint fails the build instead.

## One resolver, two callers

`docReferenceProblems($file, $allowed)` in `tests/Pest.php` is the resolver. It
was moved out of `FeaturesPathsTest`, which still calls it with the same
assertions, so there is no second copy to drift
(`todo/specs/adonis-adoption.md`, T22).

- `tests/Feature/FeaturesPathsTest.php` runs it over `FEATURES.md`.
- `tests/Feature/AgentDocPathsTest.php` runs it over every `.md` in `.ai/rules`
  and `.ai/skills`.

## What it checks

In each backticked token, and each line inside a fenced block:

- a path starting `app/`, `config/`, `routes/`, `resources/`, `database/`,
  `tests/`, `bin/`, `lang/`, `stubs/`, `.ai/`, `.githooks/` or `wiki/` must exist.
  A `*` is resolved as a glob.
- every `php artisan <name>` must be a registered command (`Artisan::all()`), for
  any namespace, not only `app:`.
- every `composer <script>` must be a script in `composer.json` or a Composer
  built-in.

A failure names the file, line and token. A token holding `<`, `{` or `$` is a
placeholder and is skipped.

## Known limits, from the helper's docblock

- `wiki/_meta/audit.json` is generated and git-ignored, so it is never required to
  exist.
- `boost:` and `brain:` commands come from dev packages that do not register in
  the testing environment, so they are not checked against Artisan.

## Intentional examples

A hypothetical path goes in `AGENT_DOC_ALLOWED` at the top of
`AgentDocPathsTest.php`, keyed by doc, each with a reason. Today that is the
`Project` worked example in the resource-spine skill. Do not add an entry to get
a failure to pass; fix the doc.

The change extended an existing gate test rather than weakening it, so the commit
carried a `Gate-Change:` trailer (`todo/specs/adonis-adoption.md`, T22). See
[[operations/documentation]] for how this fits with `wiki:lint`.
