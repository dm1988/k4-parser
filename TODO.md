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

## Completed: Schedule: Compact event rows

- [x] A collapsed event shows its UTC time, assignment and status on one line, or two on a phone, with overnight end dates and Deadhead, Changed and Corrected markers. Source, duty and rest checks, history and links moved into the expanded details.
- [x] The disclosure is a chevron on the row. On phones, Correct, Remove and Download sit in a labeled menu that closes with Escape and returns focus.
- The FDR 1 row went from 177 to 53 px at 1280 px wide, 217 to 65 px at 375 px and 237 to 65 px at 320 px. All row actions were checked in Chrome at those widths.

Commit message `feat: make schedule event rows compact`

## Completed: Schedule: Roster import workflow

- [x] Saving a roster opens a receipt with its source, coverage, counts and changes. "Import another roster" opens an empty upload form; saved receipts stay available under Recent imports.
- [x] The review shows the printed roster period and the assignment dates separately. A missing, conflicting or unclear period needs confirmed dates before cancellations are offered. Missing pages and failed files keep the import partial.
- [x] Report time changes, cancellations and unresolved matches come first, with dated UTC times before and after. Reserve blocks with different codes, such as FDR1 and R1, wait for review.
- [x] Several PDFs picked together get a review and receipt each. Each review is compared with the schedule as saved at that moment. Several screenshots remain one roster.
- Covered by new import workflow tests and a browser run with generated PDFs. Page and report time detection still needs a check with real CrewAccess PDFs.
- Run `php artisan migrate` when deploying: imports now store what they changed.

Commit message `feat: queue roster imports with separate reviews and receipts`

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
