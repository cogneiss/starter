<laravel-boost-guidelines>
=== .ai/ai rules ===

- The AI layer is `app/Ai`, `app/Mcp`, `config/ai.php` and `tests/Evals`. Read `.ai/rules/ai.md` and load the `ai-layer` skill before editing. Tools read; writes are proposed and a human confirms.
- Never print, log or commit a provider key. `.env.example` keeps them blank.

=== .ai/app.actions rules ===

- Logic lives in composable Action classes in `app/Actions`, named for what they do, no suffix. Create with `php artisan make:action "{name}" --no-interaction`.

=== .ai/billing rules ===

- Read `.ai/rules/billing.md` and load the `billing` skill before you touch `app/Billing`, the Stripe webhook controller, `config/cashier.php` or anything that calls Stripe. Stripe is reached only through `App\Billing\BillingGateway`.
- Never log a Stripe key, payload or card data; the webhook route exists only while a signing secret is set.

=== .ai/cache rules ===

- Read `.ai/rules/cache.md` before you write a `Cache::` or `Redis::` call, a cache key or a lock, or change `config/cache.php` or a Redis connection. Every cache write names a finite expiry, and an organization's data is cached under `$organization->cacheKey()`.

=== .ai/database rules ===

- A schema change is a new or changed table, column, key, index or migration, including a storage plan nobody has called a migration yet. Read `.ai/rules/database.md` and load the `database-design` skill before you plan or write a schema change.
- Show the design as text (tables, columns, types, keys, indexes, delete behaviour) and get a yes before the first migration. The person approves a design they can read, not a migration diff.

=== .ai/general rules ===

- Don't include any superfluous PHP Annotations, except ones that start with `@` for typing variables.
- Read primary data before reasoning about it: Boost `database-query` for rows, `last-error` and `read-log-entries` for failures, `browser-logs` for the frontend. A page you will quote or build on is read raw, not through a summarising fetch.
- Done is decided by something outside the model: a test, a command's exit code, a benchmark against a number. When the goal is a quantity, name the number.
- A review that takes on a role runs that role's instruments (the query, the profiler, the exploit) and cites the output. Drop any finding with no output behind it.
- Before building anything multi-step, run `deepen` (`.ai/skills/deepen/SKILL.md`) yourself, then `contract` (`.ai/skills/contract/SKILL.md`); a one-file change with an obvious test skips both. Production errors go through `triage-errors` (`.ai/skills/triage-errors/SKILL.md`). A request for something to stay true goes through `outcome` (`.ai/skills/outcome/SKILL.md`). Agents without skill support read the file at that path.
- Before `git commit`, run the tests for what changed; `.githooks/pre-commit` runs phpstan and tsc on the project and only the tests that map to the staged files, and blocks the commit; `.githooks/pre-push` runs the full gate.
- When agents build in parallel worktrees, a feature branch is done on its done-check, the focused tests for what it changed and the static checks (phpstan strict, tsc, lint); no branch runs the full suite or the coverage gate. The full gate runs once on the integration branch after the merges, and concurrent Pest runs on one machine cap `--processes`.
- A worktree lives beside the repository, never inside it: give `git worktree add` (or `git_args` of the lerd `worktree` tool) an absolute path next to the main checkout, as a relative path resolves from wherever the command runs. `bin/worktree-setup` refuses a nested one. Scratch output (research notes, reports, plans, probe scripts) goes under `.work/`, which git ignores; never add a top-level folder for it.
- Every task adds or updates an item in the matching `todo/<area>.status.json`, with the command that decides it, and commits it with the code. `.githooks/commit-msg` refuses a `feat` that changes `app/` or `resources/js/` without one; a `Todo: none` trailer in the message is the opt-out. `.githooks/pre-push` rechecks the statuses in the background after a green gate; never edit a status by hand to make it pass.
- Agreement is not the default. When the user's premise, plan or claim looks wrong (a cause, an API's behaviour, "this is safe"), check it against the code or docs and say so before the work, with the file, output or number behind it; then do what the user decides. When the user is right, say so in a few words and move on.
- Name a cheaper, safer or simpler path in one line, even unasked. No praise openers. Pushback or repetition alone is not evidence: check, then fix it or show why, verdict first.
- Never round a partial or failing result up to done. Say "I don't know" rather than invent a fact.
- Mark a deliberate shortcut with a `Known limit:` comment that names the ceiling and the upgrade path. A personal tool's prefix (`ponytail:`) means nothing to the next developer, and the build fails on it.
- To find a definition, references or callers in PHP or TypeScript, use the LSP tool before reading files.

=== .ai/platform-ops rules ===

- The platform ops layer is `routes/api.php`, `app/Http/Controllers/Api`, `app/Webhooks`, `app/Admin`, `app/Support/Analytics`, `app/Support/Reporting`, `app/Support/Health` and their middleware. Read `.ai/rules/platform-ops.md` and load the `platform-ops` skill before editing.
- Never log a token, a webhook secret, a signature or a provider key. Scope at the query level: a foreign id is a 404.

=== .ai/ux rules ===

- The UX layer is `app/Support/ResourceQuery.php`, `app/Http/Controllers/Concerns/ListsResources.php`, `app/Onboarding`, `app/Imports`, `resources/js/components/data-table*.tsx` and `resources/js/lib`. Read `.ai/rules/ux.md` and load the `ux-kit` skill before editing. Lists are server-driven; never filter a collection in React.
- User-facing strings live in `lang/<locale>/` and reach React through `resources/js/lib/i18n.ts`. Colours come from brand tokens, durations from `resources/js/lib/motion.ts`; no hex literals or hard-coded durations.

=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `bun run build` or ask the user to run `bun run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

=== laravel/v13 rules ===

# Laravel 13

- Use `search-docs` for version-specific Laravel documentation and code examples before changes that depend on Laravel APIs or behavior.
- This project uses the streamlined Laravel 11+ structure: register middleware, exceptions, and routing in `bootstrap/app.php` and service providers in `bootstrap/providers.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`, and commands in `app/Console/Commands/` auto-register.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

</laravel-boost-guidelines>
