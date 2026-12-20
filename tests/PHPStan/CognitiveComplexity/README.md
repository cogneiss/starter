# Cognitive complexity for PHPStan

In-house PHPStan extension, derived from `tomasvotruba/cognitive-complexity`
v1.3.0 by Tomáš Votruba (MIT, abandoned upstream). See `LICENSE`. It implements
the SonarSource cognitive complexity paper. Wired in by `phpstan-strict.neon`;
the reasoning is in `wiki/decisions/in-house-cognitive-complexity.md`.

## Scoring

- +1 each: `if`, `elseif`, `else`, `switch`, `match`, `for`, `foreach`, `while`,
  `do`, `catch`, ternary, `goto`, `break N` / `continue N`.
- Plus the nesting depth for `if`, `switch`, `match`, loops, `catch` and ternary.
- One `&&`, `||`, `and` or `or` run counts once: `$a && $b && $c` is +1.
- Closures and arrow functions cost nothing but deepen nesting; their body counts
  toward the enclosing function (as the paper says). They are never reported alone.
- `match` is +1 for the whole expression, not per arm.
- `??`, `??=` and `?->` score 0: they shorten code, so B1 applies.
- A class scores the sum of its own methods.

### Deviations from the paper, all inherited from upstream

Scoring is unchanged from `tomasvotruba/cognitive-complexity` 1.3.0 on purpose.
Where it differs from the paper or is easy to misread:

- Recursion is not counted, and neither is `finally`.
- `else if` (two words) scores `else` plus a nested `if`; `elseif` scores once.
- Every change of boolean operator starts a new run, so `$a && $b || $c` is +2.
  The paper's wording for mixed sequences was not rechecked against this rule.
- `break 1` and `continue 1` count +1 like `break 2`, because any argument counts.
  A bare `break` does not.
- `elseif` is not a nesting level, but the `if` that owns it is: a ternary in an
  `elseif` condition scores as if it sat one level deeper.
- The methods of an anonymous class count toward the method that creates it, and
  are also reported on their own.

Scores match upstream on every function and class in `app/`, `tests/`,
`database/` and `routes/`.

## Configuration

```neon
cognitive_complexity:
    class: 50
    function: 15
    paths:
        - {path: 'tests/*', function: 25, class: 80}
```

`paths`: the first `fnmatch` (with `FNM_PATHNAME`) against the project-relative
file wins. `*` stays inside one directory, so `tests/*` is the files directly in
`tests`; use `tests/*/*` for one level down. A pattern starting with `*` is
rejected, since it would reach `app/`. A matching entry that omits a limit leaves
the default.

## `#[AllowComplexity(max: 20, reason: 'why')]`

On a method, function or class; raises that symbol's limit only (a class
attribute does not raise its methods). Arguments must be literals. Matched by the
resolved full name `Tests\PHPStan\CognitiveComplexity\AllowComplexity`, so
`app/` code imports it from here but never needs it at runtime, and a same-named
attribute from another namespace does nothing. Errors:
`cognitiveComplexity.overrideMissingReason` (blank reason),
`cognitiveComplexity.overrideInvalidMax` (not a literal non-negative integer),
`cognitiveComplexity.uselessOverride` (`max` at or below the limit).

Other identifiers: `cognitiveComplexity.function`, `cognitiveComplexity.class`.

## Report

`composer complexity:report -- --top=20 --json [path ...]` ranks functions by
score with their limit. Exits 0 on success; an unknown option, a missing path or
a non-numeric `--top` prints the usage to stderr and exits 2.
