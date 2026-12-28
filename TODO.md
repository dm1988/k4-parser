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

## Current focus: Schedule: Schedule event legality / compliance

**Goal** — Show pilots how each saved flight or schedule activity measures up against applicable FAR requirements first, then the Kalitta CBA. Start with rest, one-in-seven and duty periods. Identify the limiting rule and what evidence supports each result.

**Current implementation** — My Schedule saves pilot-owned assignments from reviewed roster imports, selected bid lines and verified awards. The monthly agenda, search and private calendar use these records. Extract Schedule still offers a cached preview. The 30-hour guard in `FlightDutyEvent` checks export input plausibility only.

**Problem** — One leg cannot establish the full duty period, qualifying rest or seven-day history. A roster may omit crew complement, operating authority, hotel room assignment, actual release or a revised report. A gap between flights alone cannot establish compliance.

**Branch review** — The schedule from `pilot-flight-lifecycle` (`d260f94`) now supplies the history for future checks. Read the saved records and observations directly. Calendar exports supply display bounds for incomplete activities, and the agenda loads one month at a time.

- **Duty evidence** — `DutyLegLinker` checks scheduled departure and leaves ambiguous matches unlinked. Verify full-leg containment and report and release evidence. Keep proposed assignments, scheduled times and confirmed actuals distinct. A logbook OUT–IN interval can establish block time. Actual duty and qualifying rest need their own evidence.
- **Coverage** — Roster imports retain the typed `1in7` marker, source times, available time zone and crew counts. Carry source conflicts from `ScheduleResultMerger` into the checks. Verify coverage throughout each rule window. An upload's date range, a roster marker or a Pay Audit credit alone cannot establish relief.
- **First checks** — Show scheduled duty duration and the gap from release to the next report when the relevant times are supported. Apply rest and one-in-seven rules once their inputs and coverage are established.

### 1. Establish which rules apply

1. [x] Documented [Part 121 pilot schedule checks](docs/SCHEDULE_FAR_121.md) for domestic, flag and supplemental all-cargo operations, including effective dates, required evidence, time windows, thresholds, exceptions and worked boundary cases.
2. Confirmed Kalitta’s supplemental common-carriage authority in OpSpecs A001. Set both Part 117 cargo election settings to `false` locally based on the project owner’s confirmation. Verify each assignment against the OpSpecs effective on its date. The §121.513 election for eligible operations still needs confirmation. See the [Kalitta authority and configuration section](docs/SCHEDULE_FAR_121.md#kalitta-air-authority-and-configuration).
**3. Verify the agreement, amendments and letters in force on the event date. Use `storage/app/private/CBA/Kalitta_CBA_Agent_Guide.md` to locate clauses in `storage/app/private/CBA/2021_CKS CBA_Final.pdf`. The references below describe Part I §18, printed pp. 131–138 (PDF pp. 143–150). Check §2 definitions, §17 scheduling, §19 deadheading and §25 reserve as applicable. Apply each source independently and use the more restrictive applicable maximum for duty and flight time (§18.A.1).**

### 2. Build the duty history

Evaluate the pilot's reconciled schedule before display or export filters. Load the full rule window beyond the visible month, ordered by UTC with source local dates and time zones retained. Classify deadheads, training, reserve, layovers and days off under each rule. Treat unobserved intervals, unresolved revisions and day-only assignments as missing evidence wherever exact bounds or confirmed relief are required.

### 3. Evaluate each event

- **Rest** — For the next report, find the preceding duty and determine when qualifying rest began under each source. For wholly domestic pairings, including deadheads, §18.D.3 refers to the applicable FARs. Check reduced and compensatory rest where allowed. For international operations, §18.D.2 gives 11 hours through 18 hours of duty, 13 above 18 through 20, 14 above 20 through 24 and 18 above 24. Resolve the four-or-more crew provision in §18.C.3.b before applying those tiers. Account for company check-in, the 45-minute rule, subsequent assignment, hotel room availability and changes or interruptions (§18.D–F). Reconcile the §18.D.1 cross-reference with §17.L.1.a. Show the earliest supported report and any shortfall.
- **1-in-7** — Check each applicable seven-day window for continuous relief from all duty. Use each source’s definition of a day and window anchor. Compare [§121.503(c)](https://www.law.cornell.edu/cfr/text/14/121.503) where applicable and §18.G.3, which requires 24 consecutive hours free of duty. Verify roster markers against the timeline and check notice and timing for moved assignments. Show the qualifying interval or the window at risk.
- **Duty period** — Measure report through release under §18.B, including applicable travel and the later of company release or 30 minutes after terminating block-in. Evaluate flight time separately. Select limits by crew complement, operating legs and deadhead sequence under §18.C and the applicable FARs. Check scheduled limits before considering extensions, concurrence, required staffing and additional rest. Show elapsed duty, limit and remaining margin or overrun.

### 4. Present and verify

Add a compact, keyboard-accessible detail to each relevant flight and activity in the Schedule agenda. Show FAR and CBA outcomes separately with the applicable interval, measured and required values, UTC or labeled local times, citation and missing facts. Use **Meets checked rule**, **Potential conflict**, **Insufficient data**, **Unsupported** or **Not applicable**. Keep confirmed conflicts visible when another check is unknown. Label roster-only estimates as scheduled and avoid an overall legal clearance. Keep calculations outside Blade and preserve calendar exports.

**Acceptance tests** — Extend the coverage in `PilotScheduleWorkflowTest` and `DutyLegLinkerTest` for ambiguous or corrected duties and partial imports. Cover one minute below, at and above each threshold, multi-leg duties, mixed pairings, reduced rest, late hotel access, interrupted rest, different crew sizes and deadhead orders. Check seven-day windows across midnight, DST and month changes, including a conflicting marker and incomplete history. Verify that filtering events leaves results consistent, older imports identify missing evidence, and a stricter CBA rule surfaces even when the FAR check passes.

Commit message `docs: evaluate pilot lifecycle for schedule compliance`

## 6. Unified upload

**Goal** — One upload path. The service determines whether a schedule or a flight plan was uploaded.

**Current implementation** — The schedule extractor (`components/extract/form.blade.php`) and Flight Plan Brief (`livewire/flight-plan-brief.blade.php`) each have their own upload, so the user has to choose.

**Problem** — Users must know which tab handles their document before uploading.

**Constraints** — Keep the Extract Schedule and Flight Plan Brief tabs to show cached results. There is no better way to render them yet.

# Completed Tasks

Usage: keep only the 5 most recent completed tasks. Add the newest at the top, just below this line.

## Completed: Persistent pilot-owned schedule

- [x] Active, verified pilots can review and save rosters, selected bid lines and verified awards in My Schedule. Partial imports keep unrelated assignments. Ambiguous matches wait for review.
- [x] The UTC agenda links duties and legs. Pilots can search flights, correct, remove and restore assignments, and download the whole schedule or one event with stable calendar IDs. Import history links back to the extraction request.
- [x] Roster imports preserve 1-in-7 markers, available source times, time zones and crew counts. Missing bounds trigger a partial import.
- Verification covered 171 focused tests in Sail, including the private OCR fixture run separately. The frontend build and Pint passed. Fixed redundant list and timestamp handling reported by Larastan, then reran 37 affected tests. Static analysis ran once.

Commit message `feat: add a persistent pilot-owned schedule with reviewed imports and calendar downloads`

## Completed: Improve Jepp copying and tablet layout

- [x] Route and ETOPS have larger touch targets and a selection fallback for clipboard failures. Route feedback appears beside the button. The ETOPS grid uses available space alongside the sticky navigation. Checked in desktop Chrome at landscape widths with sample data. Physical iPad verification remains open.

Commit message `fix: improve Jepp copy controls and tablet layout`

## Completed: Label ETOPS entry and exit in Fuel

- [x] The `EENT` and `EEXP` rows read "ETOPS entry" and "ETOPS exit" in Fuel and the offline fuel calculator, with a gold edge and the release code underneath. Saved briefs show the labels without a new upload, and saved calculator inputs are kept.

Commit message `feat: label ETOPS entry and exit in waypoint fuel`

## Completed: Offline fuel calculator FIR boundaries

- [x] FIR boundaries are visible when the offline fuel calculator opens. Use **Hide FIR crossings** to hide them and **Show FIR crossings** to restore them.

Commit message `fix: show FIR crossings by default in the offline fuel calculator`

## Completed: Don't force PSM 6 for every document

- [x] `ScheduleInputResolver::resolve()` and `PdfImagePageTextExtractor::extractPages()` accept a `PageSegmentationMode` (PSM 3, 4 or 6) per call. Cached OCR text is kept separate for each mode.
- [x] The default stays PSM 6 for both. On seven local schedule screenshots, PSM 4 found the same number of events as PSM 6, and PSM 3 missed one. Field accuracy was not compared.

Changing the schedule cache key causes one re-read of each cached screenshot.

Commit message `feat: set OCR page segmentation mode per extraction call`
