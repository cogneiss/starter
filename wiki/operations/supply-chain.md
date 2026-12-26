---
title: Supply-chain guard and dependency cooldown
status: current
supersedes: []
code_refs:
    - bin/supply-chain-guard
    - .githooks/pre-commit
    - .github/workflows/ci.yml
    - .github/workflows/supply-chain.yml
    - osv-scanner.toml
    - bunfig.toml
    - .npmrc
    - .ncurc.json
    - tests/Feature/Docs/SupplyChainGuardTest.php
updated: 2026-12-26
---

# Supply-chain guard and dependency cooldown

Three small controls against a poisoned dependency or a leaked secret reaching
the repository. Each is cheap and runs without a model.

## The guard

`bin/supply-chain-guard` is a PHP script with no autoload. It runs from
`.githooks/pre-commit` with `--staged` (on every commit, including ones with no
PHP or TypeScript) and from the `secrets` job in `.github/workflows/ci.yml`. It
refuses six shapes: S1 a tracked `.env` other than `.env.example`; S2 a
`.gitignore` with no line that is exactly `.env`; S3 decode-then-run in a script
file (`eval(atob`, `Function(atob`, `eval(Buffer.from` and similar); S4 a
`preinstall`, `install`, `postinstall` or `prepare` script in a tracked
`package.json`; S5 an `.npmrc` without `ignore-scripts=true`, or a non-empty
`trustedDependencies`; S6 a `bun.lock` URL whose host is not `registry.npmjs.org`.
A finding prints the rule and the path, never the matching line, because that line
could hold a secret. There is no bypass flag: a wrong rule is narrowed in review.
Exit 0 is clean, 1 findings, 2 misuse.

## The cooldown

`bunfig.toml` sets `minimumReleaseAge = 604800` (7 days), so `bun install` skips
versions published inside the window. A security fix inside the window goes in
`minimumReleaseAgeExcludes` with the advisory and the approval date in a comment.
`.ncurc.json` carries the same 7-day `cooldown`, so `ncu` does not propose a
version that bun then refuses.

## The OSV scan

`.github/workflows/supply-chain.yml` runs daily at 05:23 and on demand. It
installs a pinned `osv-scanner` (checksum verified) and scans `composer.lock` and
`bun.lock` with `osv-scanner.toml`, which adds the dev dependencies that
`composer test:audit` leaves out. On failure it opens one `supply-chain` issue, or
comments on the open one. It is never a required check, because its answer
changes with the advisory database and not with the diff
([[architecture/fast-blocking-gates]]).

## Related

- [[operations/ci]] — the job table
- [[decisions/ci-quality]] — why the commit gate stays fast
