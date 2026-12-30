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

## Outdated calendar details: 
if a re-import changes only details such as the layover hotel, calendar downloads keep the old hotel (ScheduleWriter.php:262).

## 6. Unified upload

**Goal** — One upload path. The service determines whether a schedule or a flight plan was uploaded.

**Current implementation** — The schedule extractor (`components/extract/form.blade.php`) and Flight Plan Brief (`livewire/flight-plan-brief.blade.php`) each have their own upload, so the user has to choose.

**Problem** — Users must know which tab handles their document before uploading.

**Constraints** — Keep the Extract Schedule and Flight Plan Brief tabs to show cached results. There is no better way to render them yet.

# Completed Tasks

Usage: keep only the 5 most recent completed tasks. Add the newest at the top, just below this line.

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

## Completed: Schedule: Schedule event legality / compliance

- [x] My Schedule checks each saved assignment against the pilot's surrounding UTC duty history across month boundaries. Scheduled duty, rest and 24-hour relief findings show FAR and CBA citations separately, including the limiting duty rule, margins and missing evidence. Calendar exports are unchanged.
- [x] Ambiguous links, partial times, proposals, unresolved revisions and recorded roster conflicts limit the conclusions. Scheduled estimates do not establish actual duty or legal clearance.
- [x] The monthly calendar links to grouped UTC roster cards with scheduled and proposed filters. Schedule tools include import, bidding, search and company settings where available.
- [x] My Schedule labels the selected month's metrics and shows completed and remaining scheduled flight time when the current month has timed flights. The calendar highlights today in UTC, offers a way back from other months and uses distinct shapes for assignment statuses. Verified with 23 focused tests and sample data in Chrome at desktop and phone widths.
- [x] Next scheduled shares the Flight Plan Brief route summary. It shows UTC dates, times and duration, flags missing arrivals and links to the roster entry. Timed activities show their end when available. The compact header and monthly metrics use a single background per card. Schedule tools now shows the latest import, partial-import warning and history link. Verified the layout with 27 focused tests and Chrome previews at 360 and 1,024 pixels.
- [x] Admins can save airline policies by effective date. A newer version supersedes older versions. Configure authority, §121.513 applicability, both Part 117 elections, cargo defaults, UTC days and the applicable agreement from dated records. Equal confirmed elections need no cargo selection.
- [x] Reviewed roster imports recover folded duty periods and count identified operating pilots. Reimport older rosters to recover evidence missing from previous extractions. A full-leg match can resolve competing duty links. Pilots can save encrypted event overrides, including single-leg report and release. Assignment or linked duty revisions invalidate those answers. Reconfirm surrounding coverage on each check.
- Applicability requires dated authority, election, coverage and agreement evidence. See [Part 121 scope](docs/SCHEDULE_FAR_121.md) and 2021 CBA Part I §§2, 17–19, 25. The check-in timing follows §17.L.1.a and §18.D.1. Confirm amendments and letters for the date. Part 117, alternate §121.513 rules, augmented flag crews, combined reserve and exceptional sequences need separate review.
- Verification in Sail covered 133 focused tests and 737 assertions. One existing parser test raised a PHPUnit mock notice. Pint and Vite passed. Documented encrypted override types and simplified two expressions after the single Larastan run.

Commit message `feat: add a monthly roster with dated company policies and private duty and rest overrides`

Follow-up commit message `feat: clarify monthly metrics and calendar status in My Schedule`

Follow-up commit message `feat: reuse the flight brief route summary for the next scheduled assignment`

## Completed: Persistent pilot-owned schedule

- [x] Active, verified pilots can review and save rosters, selected bid lines and verified awards in My Schedule. Partial imports keep unrelated assignments. Ambiguous matches wait for review.
- [x] The UTC agenda links duties and legs. Pilots can search flights, correct, remove and restore assignments, and download the whole schedule or one event with stable calendar IDs. Import history links back to the extraction request.
- [x] Roster imports preserve 1-in-7 markers, available source times, time zones and crew counts. Missing bounds trigger a partial import.
- Verification covered 171 focused tests in Sail, including the private OCR fixture run separately. The frontend build and Pint passed. Fixed redundant list and timestamp handling reported by Larastan, then reran 37 affected tests. Static analysis ran once.

Commit message `feat: add a persistent pilot-owned schedule with reviewed imports and calendar downloads`
