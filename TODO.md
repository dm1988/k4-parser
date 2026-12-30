# TODO Usage

- Sections:
  - TODO Usage
  - Product and UI rules
  - Tasks
  - Completed tasks
1. Complete numbered tasks in order
2. Focus on one task at a time indicated by `Current focus: ` in h2 title
3. Only complete assigned task
4. Mark completed by [x] and replacing `Current focus: ` with `Completed: `
5. Reference `# Codex Usage Rules` in AGENTS.md
6. Create a commit message for each task
7. Each task should consist of: Goal, Current implementation, Problem.
8. Definitions:
   1. FP = Flight Plan more likely the flight plan brief tool

Optionally add references and constraints.

# Product and UI rules

- Use Aviation Blue for structure, Compass Gold for primary emphasis, and the existing light/dark theme tokens.
- Keep operational values compact and scannable; use monospaced text for codes, times, routes, coordinates, and numeric planning values.
- Label every time basis and fuel unit. Never silently mix UTC/local or pounds/kilograms.
- Distinguish `not present in this release` from `not supported yet`. Do not render zero, empty text, or a green status for missing data.
- Preserve source evidence internally for Weather, ETOPS, Fuel Score, and Weight & Balance.
- Reuse Blade components and view data; do not parse, normalize, query, or authorize inside Blade.
- Every interactive control needs keyboard access, visible focus, an accessible name, and a useful loading/empty/error state.

# Tasks

Priority order. Unified upload is the largest remaining change.

## 6. Unified upload

**Goal** — One upload path. The service determines whether a schedule or a flight plan was uploaded.

**Current implementation** — The schedule extractor (`components/extract/form.blade.php`) and Flight Plan Brief (`livewire/flight-plan-brief.blade.php`) each have their own upload, so the user has to choose.

**Problem** — Users must know which tab handles their document before uploading.

**Constraints** — Keep the Extract Schedule and Flight Plan Brief tabs to show cached results. There is no better way to render them yet.

# Completed Tasks

Usage: keep only the 5 most recent completed tasks. Add the newest at the top, just below this line.

## Completed: Schedule: Flight block time on re-import

- [x] A re-import that changes only a flight's block time now lists the change in the review, updates the saved flight and advances its calendar revision. An import without a block time keeps the saved one.
- Covered by one new import test, which failed before the fix. 104 schedule tests and 611 assertions passed.

Commit message `fix: update saved flight block time when a re-import changes it`

## Completed: Schedule: Outdated calendar details

- [x] A re-import that changes only an activity's title or hotel now lists the change in the review, updates the saved activity and advances its calendar revision under the same event UID.
- [x] Other changed details, such as the activity code, are saved without a new revision. An import that omits the hotel keeps the saved one.
- Covered by two new import tests, which failed before the fix. With both schedule fixes in place, 265 schedule tests and 1,502 assertions passed.

Commit message `fix: update saved activity details when a re-import changes them`

## Completed: Schedule: Possible duplicate entries

- [x] An imported item that could match several saved entries no longer reserves them, so a later item in the same upload updates its own entry instead of being added as a duplicate. Items are checked again as others settle, so upload order no longer decides the result.
- [x] Undecided items that share candidates all wait for review, and the review rejects applying two items to the same entry. Candidates are still never offered for removal.
- Covered by three new import tests for tied flights and layovers, which failed before the fix.

Commit message `fix: keep ambiguous schedule matches from duplicating later items`

## Completed: Keep Flight Plan Brief tasks accessible in landscape

- [x] The sidebar pins to the top of the viewport as the brief scrolls. When space is tight, the task list scrolls independently under the Task heading. Verified with an FMS sample at tablet sizes in desktop Chrome. Physical iPad verification remains open.
- [x] The flight number and route stay visible beside Task on every sidebar page at widths of 1,024 pixels and above. Checked all 14 task types at 1,024, 1,280 and 1,440 pixels in desktop Chrome, including the return-to-summary button.

Commit message `fix: keep the flight plan task sidebar pinned while links scroll`

## Completed: Schedule: Retain extracted event cards and duty downloads

- [x] **View details** opens the saved flight card with available local flight and duty times, aircraft, tracking, airport information and crew names, roles and counts. Activity details include available hotel, crew and duration. New roster observations keep display data encrypted without crew identifiers or raw OCR. Older imports need reimporting to recover omitted fields.
- [x] The private duty download uses the linked duty when available or the extractor's validated local offsets. Changed routes or times invalidate those offsets. Duty download permissions still apply.
- [x] **View details** loads one assignment through a separate Livewire component. The card uses saved or cached airport labels and falls back to the airport code on a cache miss.
- The airport cache follow-up passed 13 focused tests and 93 assertions. Opening a card with one cached airport and one cache miss sent zero HTTP requests.
- Verification covered 179 focused tests and 801 assertions, including cache expiry, sparse repeat imports, access control and duty export bounds. Pint and Vite passed. Simplified the redundant null-safe access flagged by the single Larastan run.

Commit message `feat: retain extracted event details and duty downloads in My Schedule`

Follow-up commit message `perf: keep airport provider requests out of saved schedule cards`
