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

## Plan: Schedule: Schedule event legality / compliance

**Goal** — Show pilots how each extracted schedule event measures up against applicable FAR requirements first, then the Kalitta CBA. Start with rest, one-in-seven and duty periods. Identify the limiting rule and what evidence supports each result.

**Current implementation** — Extract Schedule renders flight and event cards from cached results. The parser recognizes `1in7` entries. `FlightDutyEvent` derives UTC duty bounds for calendar export from leg and duty times. Its 30-hour check guards against implausible input. It has no regulatory meaning.

**Problem** — One leg cannot establish the full duty period, qualifying rest or seven-day history. A roster may omit crew complement, operating authority, hotel room assignment, actual release or a revised report. A gap between flights alone cannot establish compliance.

### 1. Establish which rules apply

1. [x] Documented [Part 121 pilot schedule checks](docs/SCHEDULE_FAR_121.md) for domestic, flag and supplemental all-cargo operations, including effective dates, required evidence, time windows, thresholds, exceptions and worked boundary cases.
2. Confirmed Kalitta’s supplemental common-carriage authority in OpSpecs A001. Set both Part 117 cargo election settings to `false` locally based on the project owner’s confirmation. Verify each assignment against the OpSpecs effective on its date. The §121.513 election for eligible operations still needs confirmation. See the [Kalitta authority and configuration section](docs/SCHEDULE_FAR_121.md#kalitta-air-authority-and-configuration).
**3. Verify the agreement, amendments and letters in force on the event date. Use `storage/app/private/CBA/Kalitta_CBA_Agent_Guide.md` to locate clauses in `storage/app/private/CBA/2021_CKS CBA_Final.pdf`. The references below describe Part I §18, printed pp. 131–138 (PDF pp. 143–150). Check §2 definitions, §17 scheduling, §19 deadheading and §25 reserve as applicable. Apply each source independently and use the more restrictive applicable maximum for duty and flight time (§18.A.1).**

### 2. Build the duty history

Evaluate the merged schedule before display or export filters. Order events by UTC, retain local dates and time zones, and link all legs of one duty to a single report and release. Keep scheduled and actual times separate. Track source coverage, duplicates, conflicting times and missing history across uploads and month boundaries. Classify deadheads, training, reserve, layovers and days off under each rule. Never assume an unobserved interval was duty-free.

### 3. Evaluate each event

- **Rest** — For the next report, find the preceding duty and determine when qualifying rest began under each source. For wholly domestic pairings, including deadheads, §18.D.3 refers to the applicable FARs. Check reduced and compensatory rest where allowed. For international operations, §18.D.2 gives 11 hours through 18 hours of duty, 13 above 18 through 20, 14 above 20 through 24 and 18 above 24. Resolve the four-or-more crew provision in §18.C.3.b before applying those tiers. Account for company check-in, the 45-minute rule, subsequent assignment, hotel room availability and changes or interruptions (§18.D–F). Reconcile the §18.D.1 cross-reference with §17.L.1.a. Show the earliest supported report and any shortfall.
- **1-in-7** — Check each applicable seven-day window for continuous relief from all duty. Use each source’s definition of a day and window anchor. Compare [§121.503(c)](https://www.law.cornell.edu/cfr/text/14/121.503) where applicable and §18.G.3, which requires 24 consecutive hours free of duty. Verify roster markers against the timeline and check notice and timing for moved assignments. Show the qualifying interval or the window at risk.
- **Duty period** — Measure report through release under §18.B, including applicable travel and the later of company release or 30 minutes after terminating block-in. Evaluate flight time separately. Select limits by crew complement, operating legs and deadhead sequence under §18.C and the applicable FARs. Check scheduled limits before considering extensions, concurrence, required staffing and additional rest. Show elapsed duty, limit and remaining margin or overrun.

### 4. Present and verify

Add a compact, keyboard-accessible detail on each flight and event card. Show FAR and CBA outcomes separately with the applicable interval, measured and required values, UTC or labeled local times, citation and missing facts. Use **Meets checked rule**, **Potential conflict**, **Insufficient data**, **Unsupported** or **Not applicable**. Keep confirmed conflicts visible when another check is unknown. Label roster-only estimates as scheduled and avoid an overall legal clearance. Keep calculations outside Blade and preserve calendar exports.

**Acceptance tests** — Cover one minute below, at and above each threshold, multi-leg duties, mixed pairings, reduced rest, late hotel access, interrupted rest, different crew sizes and deadhead orders. Check seven-day windows across midnight, DST and month changes, including a conflicting marker and incomplete history. Verify that filtering events leaves results consistent, older cached schedules identify missing evidence, and a stricter CBA rule surfaces even when the FAR check passes.

Commit message `docs: plan per-event schedule duty and rest checks`

## 6. Unified upload

**Goal** — One upload path. The service determines whether a schedule or a flight plan was uploaded.

**Current implementation** — The schedule extractor (`components/extract/form.blade.php`) and Flight Plan Brief (`livewire/flight-plan-brief.blade.php`) each have their own upload, so the user has to choose.

**Problem** — Users must know which tab handles their document before uploading.

**Constraints** — Keep the Extract Schedule and Flight Plan Brief tabs to show cached results. There is no better way to render them yet.

# Completed Tasks

Usage: keep only the 5 most recent completed tasks. Add the newest at the top, just below this line.

## Completed: Keep Flight Plan Brief tasks accessible in landscape

- [x] The sidebar pins to the top of the viewport as the brief scrolls. When space is tight, the task list scrolls independently under the Task heading. Verified with an FMS sample at tablet sizes in desktop Chrome. Physical iPad verification remains open.
- [x] The flight number and route stay visible beside Task on every sidebar page at widths of 1,024 pixels and above. Checked all 14 task types at 1,024, 1,280 and 1,440 pixels in desktop Chrome, including the return-to-summary button.

Commit message `fix: keep the flight plan task sidebar pinned while links scroll`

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
