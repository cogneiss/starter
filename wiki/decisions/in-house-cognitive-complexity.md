---
title: Decision log, in-house cognitive complexity rule
status: current
supersedes: []
code_refs:
    - tests/PHPStan/CognitiveComplexity/extension.neon
    - tests/PHPStan/CognitiveComplexity/ComplexityVisitor.php
    - tests/PHPStan/CognitiveComplexity/LimitResolver.php
    - tests/PHPStan/CognitiveComplexity/AllowComplexity.php
    - tests/PHPStan/CognitiveComplexity/Configuration.php
    - tests/PHPStan/CognitiveComplexity/bin/report.php
    - tests/Unit/PHPStan/CognitiveComplexityRulesTest.php
    - phpstan-strict.neon
    - composer.json
updated: 2026-12-23
---

# Decision log, in-house cognitive complexity rule

## Why

`tomasvotruba/cognitive-complexity` (v1.3.0) is abandoned upstream, and
`composer audit` flagged it, so `composer.json` carried an `ignore-abandoned`
entry. No maintained PHPStan package does the same job: symplify has no
equivalent, and artemeon's has no tagged release. The code is small and MIT, so
it moved into `tests/PHPStan/CognitiveComplexity/` with the licence kept and
`composer remove --dev` dropped the dependency and the ignore entry.

## Behaviour kept

Scores are identical to upstream: a script ran both analysers over 2917
functions and 648 classes (`app/`, `tests/`, `database/`, `routes/`, Laravel's
`Support`) and found no difference. Limits stay at 15 per function and 50 per
class, and `composer test:strict` still reports 0 findings.

## Improvements

- **`#[AllowComplexity(max:, reason:)]`** raises one symbol's limit. The reason is
  required; a blank one, or a `max` at or below the limit, is an error. The
  attribute lives under `tests/`, and the rule matches it by its resolved full name, so
  production code never depends on a `Tests\` class at runtime. The only
  `Attributes` folder in `app/` belongs to analytics, so it was not a fit.
- **Messages** carry the score, the limit and the top three contributors with
  lines, and each error has an identifier (`cognitiveComplexity.function`,
  `.class`, `.overrideMissingReason`, `.overrideInvalidMax`, `.uselessOverride`).
- **Path limits** via `cognitive_complexity.paths`, first `fnmatch` (`FNM_PATHNAME`) wins; a pattern starting with `*` is rejected. None is
  configured: `tests/` is analysed by the strict run and gets no looser limit.
- **`composer complexity:report`** ranks the worst functions; it never gates.

## Alternatives that lost

Keeping the abandoned package (audit noise, no fix path); a fork on Packagist
(a package to maintain for ~300 lines); artemeon's package (untagged); symplify
(no such rule).

## Known limits

The report reads its limits from `phpstan-strict.neon` with a regex and ignores
`paths`. A class attribute raises the class limit only, not its methods'.
