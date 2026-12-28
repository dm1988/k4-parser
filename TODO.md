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

## Completed: Fix the Livewire save-state JavaScript test

- [x] The test finds Livewire's `$wire` setup by pattern instead of a generated variable name (`1268b52`). All 72 tests in `crew-bids.test.js` pass.

Commit message `test: find Livewire's $wire setup by pattern, not bundler name`
