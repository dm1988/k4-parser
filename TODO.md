# TODO Usage

- Sections:
  - TODO Usage
  - Product and UI rules
  - Long-term plan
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

# Long-term plan

Connect the pilot workflow from bid award and roster through dispatch release, confirmed logbook entry, and period review. Make integration of `pilot-flight-lifecycle` into `main` the first major milestone. Both branches already implement parts of My Schedule, and the lifecycle branch also contains saved releases, Logbook and LogTen Pro import, expanded flight search, flight-time reporting, and a partial pay audit.

- **Integrate.** Reconcile the shared schedule first, then bring in the features that depend on it. Merge in reviewable slices and keep the newer roster, calendar, parser, and API behavior from `main` covered.
- **Pilot release.** Rehearse upgrades and rollback, then open Schedule, saved releases, Logbook, and flight search to a limited cohort. Give Pay Audit its own release checkpoint because it depends on verified rules and input evidence.
- **Consolidate.** Add unified upload once the document workflows share a stable foundation. Move dashboard and export entry points after the cohort confirms parity, then retire legacy paths after the rollback window.

Use the [lifecycle design](docs/pilot-flight-lifecycle/FEATURES_END_TO_END.md) for data and rollout decisions. The `pilot-flight-lifecycle` branch contains the detailed implementation checkpoints and remaining work under `pilot-flight-lifecycle/FEATURES_IMPLEMENTATION.md`, `pilot-flight-lifecycle/TODO.md`, and `pilot-flight-lifecycle/PAY_AUDIT_RULES.md`.

# Tasks

Work in priority order. Integration starts with task 6.

## 6. Integrate pilot-flight-lifecycle into main

**Goal** — Establish one pilot schedule and one migration path for the lifecycle features.

**Current implementation** — Both branches have pilot-owned schedules, roster and bid imports, search, and calendar downloads. `main` also has the newer roster review queue, import receipts, schedule corrections and compliance settings, and the schedule extraction API.

**Problem** — The branches overlap in schedule models, import code, migrations, and routes. Lifecycle features rely on those same records for release, logbook, and audit links.

- [x] Compare the current branch tips and map shared migrations, routes, feature gates, and data contracts. Choose merge or selective porting for each slice based on that review.
- [ ] Reconcile schedule identity and source precedence. Preserve saved assignment IDs, manual corrections, import history and receipts, UTC times, calendar UIDs and revisions, and the existing duty-to-leg links. Verify that roster changes still reconcile with bid awards.
- [ ] Prove fresh installs and upgrades from an existing `main` schema on SQLite and MySQL. Check roster and bid imports, calendar downloads, the schedule API, and access gates before merging the schedule foundation.

### Branch comparison and integration decisions

Reviewed `main` at `40864d1` and `pilot-flight-lifecycle` at `d260f94` against their merge base `8d7ac19`. The local tips matched their `origin` tracking refs. There are 174 commits unique to `main`, 56 unique to the lifecycle branch, and 111 paths touched on both sides. A read-only merge preview surfaced conflicts in schedule imports, Flight Plan Brief, search, navigation, routes, and feature configuration. Use `main` as the base and bring over lifecycle work in dependency order.

**Schema.** The nine shared schedule migrations are byte-for-byte identical. They create the five schedule tables and add duty links, extract-request provenance, corrected fields, and correction history. Keep them as-is alongside the 15 migrations unique to `main`, including schedule compliance, import receipts, the schedule API, and airports. Bring in the 19 lifecycle-only migrations with their release, Logbook, and Pay Audit slices. The release and Logbook leg references become null on leg deletion, and leg-scoped audit inputs are deleted with the leg. Preserve existing leg IDs and verify how later duplicate repair affects those links before rollout.

| Slice | Decision | Routes, gates, and data contracts |
| --- | --- | --- |
| Schedule and roster | Selectively port lifecycle schedule status and handoffs onto `main`. Reuse its duty linker, which already uses arrival time to disambiguate overlapping duty windows. | Keep `schedule.*`, including roster review, receipts, event and duty downloads, and the existing schedule, extractor, and Crew Bids gates. Preserve owner-scoped import replay keys, occurrence keys, baseline and current observations, explicit cancellation after confirmed coverage, saved corrections and compliance overrides, and iCalendar UID and revision. Keep `main`’s active scope so duplicate assignments stay out of search, matching, and audit evidence. |
| Saved releases | Merge the new release models, migration, and save/link code as a slice. Selectively port replacement upload and restore into the current Brief. | Add `/flight-plan-brief/saved`. Keep `flight_release` and `pilot_schedule` checks together through `save-flight-releases` and give the new entry point its own rollout switch. Keep one active brief per owner, a durable release per owner and fingerprint, at most one selected release per leg, and the original result key for delay history. Verify that reopening a saved release preserves `main`’s result-key guard and keeps user-entered ramp fuel scoped to the right brief. |
| Logbook and flight-time reports | Merge the Logbook-specific files and migrations as a slice after saved releases. Selectively port shared model relationships, schedule actions, and navigation links. | Add `/logbook/*` and `/reports/flight-time` under `pilot_schedule` and `pilot_logbook` with `use-pilot-logbook`. Keep one entry per linked leg, confirmed revision history, owner-scoped LogTen preview and apply, and confirmed-only totals and CSV exports. Scheduled or release times remain labelled suggestions. |
| Flight search and navigation | Selectively port the multi-source query, suggestions, and new links into `main` after the release and Logbook routes exist. Stage the default navigation switch with the cutover. | Extend `/flights/search` with `q` and `source` and add `/flights/search/suggestions`. Keep existing filter URLs and the schedule gate. Authorize each source independently, group matches by the existing leg ID, and retain unlinked releases and confirmed entries as separate results. Keep the extractor and delay history reachable throughout rollout. |
| Pay Audit and fleet | Merge the audit-specific files and migrations together. Selectively port Fleet, profile, and admin changes onto the current Crew Bids and aircraft code. | Add `/audits/pay` and saved runs under the Schedule, Logbook, and Pay Audit gates with `use-pay-audit`. Calendar PDFs keep their own policy for admins and eligible pilots viewing published documents. Use current confirmed OUT–IN actuals, schedule and award evidence, versioned payroll periods, and immutable saved runs. Keep the pilot’s audit fleet separate from `main`’s Crew Bids fleet preference. |
| APIs and runtime | Keep `main`’s configuration and dependencies as the base. Selectively add lifecycle gates and any supporting configuration with their feature slices. | Preserve airport lookup, Sanctum device tokens, `schedule_api`, the schedule extraction worker, the Colima volume setup, and existing rollout defaults. Keep the new lifecycle entry points off until their rollout checks pass. |

Proposed commit message `feat: integrate the pilot lifecycle schedule foundation`

## 7. Connect releases, Logbook, and flight search

**Goal** — Let a pilot find a scheduled leg, save its release, confirm actual flight time, and review the resulting record.

**Current implementation** — The lifecycle branch has saved release revisions, Logbook drafts and amendments, LogTen Pro import, flight-time reports, and search spanning those sources. `main` has Schedule and Flight Plan Brief workflows that the new features must join.

**Problem** — Branch implementations need to use the reconciled schedule and current brief behavior before pilots can rely on the handoffs.

- [ ] Port saved releases and link them to a schedule leg when the match is clear. Check recall ordering, ambiguous matches, replacement uploads, and existing delay history.
- [ ] Port Logbook, LogTen Pro preview and duplicate review, CSV export, and flight-time reporting. Verify overnight actuals, amendments, and that only confirmed revisions count in reports.
- [ ] Expand flight search across schedule legs, saved releases, and confirmed entries. Check grouped results, matching source links, ownership, and the recorded date versus UTC date behavior at midnight.

Proposed commit message `feat: connect saved releases and logbook to pilot schedules`

## 8. Release the core lifecycle to a pilot cohort

**Goal** — Put the connected Schedule, release, Logbook, and search workflows in pilot hands with a tested rollback path.

**Current implementation** — `main` gates My Schedule. The lifecycle branch records focused SQLite coverage and lists remaining MySQL, browser, and production migration checks.

**Problem** — Existing tests do not establish upgrade safety, concurrent writes, or browser behavior on the integrated branch.

- [ ] Check import replay, concurrent submissions, release saves, and LogTen applies on MySQL. Review SQLite and MySQL query plans with representative pilot history.
- [ ] Run an end-to-end workflow with authorized CrewAccess and release samples in a private environment. Check the branch's reported OCR failure and verify desktop, tablet, and phone layouts, keyboard access, and light and dark modes.
- [ ] Document feature flags in `.env.example`. Rehearse backup, migration, and any needed restartable backfill with a dry run and outcome counts. Exercise disabling the new entry points while preserving pilot data and existing reads, then enable the core workflows for a limited cohort.

Proposed commit message `feat: prepare the core pilot lifecycle for cohort rollout`

## 9. Unify schedule and flight plan upload

**Goal** — Offer one upload entry point that sends a roster or a flight release to its existing workflow.

**Current implementation** — Schedule Extractor and Flight Plan Brief have separate upload entry points. My Schedule has its own roster review queue on `main`, and the lifecycle branch adds replacement upload from an active brief.

**Problem** — Users need to choose the tool before selecting their document, and a shared entry point must preserve each workflow's review and save behavior.

- [ ] Identify the document from its contents when possible. Ask for the type when uncertain and reuse the selected file.
- [ ] Send rosters to schedule review and flight releases to brief processing. Preserve separate roster reviews and receipts, explicit schedule and timeline saves, and the active brief if an upload fails or is cancelled.
- [ ] Keep Extract Schedule and Flight Plan Brief available for cached results. Verify existing access checks, file limits, and error handling through the shared entry point.

Proposed commit message `feat: unify schedule and flight plan uploads`

## 10. Complete and release Pay Audit

**Goal** — Give pilots a period audit they can trace to confirmed actuals, supporting records, and verified pay rules.

**Current implementation** — The lifecycle branch has payroll calendars, immutable saved runs, audit preparation, a daily comparison table, and partial calculations for credits, guarantees, and premiums.

**Problem** — Several pay categories and evidence paths are unfinished. A saved report needs to show which values are calculated, conditional, missing inputs, or unsupported.

- [ ] Integrate audit preparation, payroll calendar administration, and saved runs with the shared schedule and Logbook. Confirm actuals and duty links feed the correct dates, including overnight and period boundaries.
- [ ] Finish evidence-backed credits, guarantees, and premiums before per diem, banks, the gross pay calculation, and authorized exports. Keep unsupported cases visible and verify supported results against contract examples and an owner-authorized Rainmaker comparison.
- [ ] Verify concurrent audit and statement saves on MySQL, reproducible historical runs, and print and export parity. Release Pay Audit to its cohort after these checks pass.

Proposed commit message `feat: release the pilot pay audit with verified calculations`

## 11. Cut over dashboard, navigation, and exports

**Goal** — Make the integrated workflows the default once pilots can reach their existing data and get equivalent exports.

**Current implementation** — The dashboard opens the extractor. Existing tools still serve their own entry points, calendar exports, and delay history.

**Problem** — Existing bookmarks, calendar clients, and historical records rely on those paths while pilots move to the lifecycle workflows.

- [ ] Compare calendar and award exports, Flight Plan Brief and delay history, reports, and historical links with the enabled cohort. Check account deletion and ownership across search, reports, and exports.
- [ ] Switch dashboard, navigation, and export reads where parity is verified. Preserve routes or redirects used by existing clients, and monitor rollout and rollback.
- [ ] Inventory legacy readers, writers, and retention requirements, including fleet `flight_events`. Retire eligible paths after all consumers have migrated and the rollback window has closed.

Proposed commit message `feat: make the pilot lifecycle the default workflow`

# Completed Tasks

Usage: keep only the 5 most recent completed tasks. Add the newest at the top, just below this line.

## Completed: Faster PHP tests

- [x] PHPUnit compiles Blade views under `bootstrap/cache/testing-views` to avoid repeated reads from Colima's host-mounted storage. Laravel reuses configuration and routes within each test process.
- [x] The CI test job uses the in-memory SQLite database required by the suite and skips starting MySQL.
- The same 40 tests and 158 assertions took 44.7 seconds before and 7.7 seconds after in Sail. A separate 107-test sample passed, as did 66 tests with two parallel workers.

Commit message `perf: speed up Laravel test startup and Blade rendering`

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
