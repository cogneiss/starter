---
title: Interface primitives
status: current
supersedes: []
code_refs:
    - resources/js/components/empty-state.tsx
    - resources/js/lib/empty-state-copy.ts
    - resources/js/components/confirm-dialog.tsx
    - resources/js/components/detail-drawer.tsx
    - resources/js/components/alert-error.tsx
    - resources/js/lib/http-errors.ts
    - resources/js/hooks/use-pending-patch.ts
    - app/Support/UserFriendlyExceptionRegistrar.php
    - app/Data/RecordPeekData.php
    - tests/Feature/FriendlyErrorTest.php
    - tests/Mutations/phase7-peek-scope.patch
    - resources/js/components/date-picker.tsx
    - resources/js/components/date-range-picker.tsx
    - resources/js/components/searchable-select.tsx
    - resources/js/components/error-boundary.tsx
    - resources/js/components/file-drop-zone.tsx
    - resources/js/hooks/use-unsaved-changes.ts
    - resources/js/lib/unsaved-changes.ts
    - app/Actions/FindOrganizationOptions.php
    - app/Actions/RenderInlineMarkdown.php
    - app/Data/AnnouncementData.php
updated: 2026-12-26
---

# Interface primitives

Four things every screen needs and every screen otherwise invents its own
version of: nothing-here, are-you-sure, something-broke, and a look at one
record without leaving the list.

## Empty states

`<EmptyState>` is the one way this application says there is nothing here, and
the copy is keyed rather than passed in at the call site
(`resources/js/lib/empty-state-copy.ts`). Two consequences worth having: the
same list reads the same way everywhere it appears, and a screen nobody wrote
copy for still says something useful instead of showing a blank panel.

Where there is one obvious next thing to do, the copy carries it as an action.
Where there is not, it says so and offers nothing.

## Confirmation

`useConfirm()` opens `<ConfirmDialog>` and resolves to the answer. Callers pass
an intent — what kind of thing is being confirmed — and not a colour, so the
dialog decides how a destructive answer looks and no call site has to remember
which button variant means "this cannot be undone".

## Errors people can read

Two halves, one wording. `App\Support\UserFriendlyExceptionRegistrar` writes the
sentence for failures the server can answer with a page;
`resources/js/lib/http-errors.ts` holds the same table for failures it cannot —
an Inertia visit that came back as something other than a page, and the plain
XHR the palette and the streaming views make — the read API answers through
this same JSON path regardless of the `Accept` header a client sent. A 403
reads the same whichever half of the application noticed it, and a 419 offers
to retry rather than blaming the reader (`tests/Browser/CsrfRetryTest.php`);
that toast stays up until the person acts on it, since it is the only way back
to the lost submission. A 500 carries the same reference the error reporter
recorded, so a person quoting the error can be matched to the report — see
[[operations/ops-error-reporting]].

## The detail drawer

`<DetailDrawer>` is opened by the address bar — `?peek=<id>` — so a row can be
linked to, shared and reopened. It renders the `peek` page prop and nothing
else: it never fetches a record itself. Whatever scope the controller looked the
record up in is the only way one reaches the screen, so an id from another
organization is a 404 rather than a drawer with someone else's details in it.
`tests/Mutations/phase7-peek-scope.patch` is the proof that the scope, and not
the component, is what is doing the work:

```bash
bin/prove-control.sh phase7-peek-scope DetailDrawer
```

Escape closes the drawer and hands the keyboard back to the row that opened it —
see [[domains/ux-motion-and-a11y]] for the rest of the focus rules.

## Optimistic inline edits

`usePendingPatch()` keys pending state by record rather than holding one flag,
because two rows can be edited at once: each keeps its own spinner and its own
optimistic value. A refused patch drops the optimistic value, so the row returns
to whatever the server last said it was, and the reason arrives as the flash
toast the server sent — the same way every other outcome in this application is
announced.

## Date pickers

`DatePicker` shows one date in a popover calendar (`react-day-picker`); choosing a
day closes it and blurs the field. `DateRangePicker` shows two typeable inputs, a
calendar and presets in one popover. The typed inputs stay on purpose: range mode
always starts with a start date, so they are the only way to say "until X" with no
start. The list filters use it ([[domains/ux-filters-and-saved-searches]]) and the
API token form uses `DatePicker` for the expiry.

## Searchable select

`SearchableSelect` is a picker whose options the server filters; React never
narrows the list. Typing waits 300 ms, then asks for the matches, and the chosen
option is remembered so its label stays visible when a later search does not
return it. The admin credit and announcement forms use it with
`App\Actions\FindOrganizationOptions`, which returns at most 20 organizations
matching a name search plus the one already selected.

## Error boundary

`ErrorBoundary` catches a component that throws while rendering. `app.tsx` wraps
the whole app with a root fallback, and `app-sidebar-layout.tsx` wraps only the
page content, so a failing page leaves the sidebar and header usable. The caught
error is never shown, because its message is not a sentence for a person; the
panel has a reset button.

## Unsaved changes

`useUnsavedChanges(form.isDirty)` raises the browser's own warning on reload or
tab close and puts an in-app link to the confirm dialog, replaying the visit if
the person agrees. `leavesPage()` decides what counts as leaving: a get visit that
is not a prefetch, an async visit or a partial reload, to a different path. Known
limits, from the hook's comment: the browser Back button and posts such as
switching organization or signing out are not caught.

## File drop zone

`FileDropZone` takes one file, dropped or chosen, with the native input still the
control for keyboard users. It checks the extension against `accept` and says so
when more than one file is dropped; the server repeats every check
([[domains/ux-import-and-uploads]]).

## Inline Markdown in banners

An announcement body is inline Markdown: strong, emphasis, code and links, nothing
else. `App\Actions\RenderInlineMarkdown` squishes the text onto one line so no
block syntax forms, strips raw HTML and unsafe links, allows only
`a`, `code`, `em` and `strong`, keeps only `http`, `https`, `mailto` and
site-relative link targets, and adds `target="_blank"` and
`rel="noopener noreferrer"` to external links. `AnnouncementData` sends the result
as `body_html`.

## Related

- [[domains/ux-list-kit]] — where the drawer and the bulk confirmations are used
- [[domains/ux-motion-and-a11y]] — motion, focus and announcements

`resources/js/lib/empty-state-copy.ts` gained an `ai-proposals` entry for the
proposals inbox ([[domains/ai-proposals-inbox]]).
