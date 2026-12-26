- The UX layer is `app/Support/ResourceQuery.php`, `app/Http/Controllers/Concerns/ListsResources.php`, `app/Onboarding`, `app/Imports`, `resources/js/components/data-table*.tsx` and `resources/js/lib`. Read `.ai/rules/ux.md` and load the `ux-kit` skill before editing. Lists are server-driven; never filter a collection in React.
- User-facing strings live in `lang/<locale>/` and reach React through `resources/js/lib/i18n.ts`. Colours come from brand tokens, durations from `resources/js/lib/motion.ts`; no hex literals or hard-coded durations.

@scoped(['app/Support/ResourceQuery.php', 'app/Http/Controllers/Concerns/**', 'app/Onboarding/**', 'app/Imports/**', 'resources/js/components/data-table*.tsx', 'resources/js/lib/**', 'resources/js/hooks/**', 'app/Support/Spreadsheets/**', 'config/uploads.php', 'app/Actions/ApplyBulkAction.php'])
- Scoping is query-level. `findListed()` resolves a record inside the organization's own query, so a foreign id is a 404. A post-fetch `if ($record->organization_id !== ...)` is not a control.
- The CSV export is the same scoped, filtered query as the list. An export that rebuilds its own query is a silent bulk leak; `tests/Feature/CrossOrgLeakTest.php` covers it.
- A bulk action carries either explicit ids or `allMatching`, a predicate `App\Actions\ApplyBulkAction` re-runs against the scoped query. Every record goes through the gate individually, never once for the whole selection.
- `ResourceQuery::fromRequest()` and `ResourceQuery::toQueryParameters()` are the only two places the URL encoding exists. Change both or a shared link stops reproducing the screen.
- An upload is written as a temporary record and scanned before it is promoted. With no scanner configured the kit uses `NullScanner` and promotes on trust, which `app:doctor` reports rather than hides.
- Spreadsheets go through `app/Support/Spreadsheets` only: values are written as text so a leading `=` is never a formula, and an archive that expands past `uploads.max_expanded_mb` is refused.
@endscoped
