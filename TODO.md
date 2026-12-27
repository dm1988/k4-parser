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

Priority order. Production checks come first because they confirm live fuel and upload behavior. The failing test comes next because it hides K4 Bids save-state regressions. OCR tuning follows. Unified upload is the largest change and is last.

## Completed: App regressions

- [x] The Flight Plan task menu expands inline on smaller screens. Tablet widths use two columns, and the list scrolls independently without locking the page. The main application menu is unchanged.
- [x] Fuel Score calculates each UTC ETA from Off time plus cumulative flight time. Each ATA affects only its own waypoint’s early or late comparison.

## 300ERSF Common messages
The message "DUE TO THE B777-300ERSF CONVERSION, THE FOLLOWING STATUS MESSAGES MAY BE DISPLAYED: DETECTOR IFES SMOKE, IFES COOLING FAN, NITROGEN GEN SYS THE FOLLOWING EICAS MESSAGE MAY BE DISPLAYED PASS OXYGEN LOW ENGINEERING ORDER (EO) 25-01 COVERS THESE DIFFERENCES AND MAINTENANCE WRITE UP NOT REQUIRED."
and 
"TIRE PRESSURE INDICATION SYSTEM DEACTIVATED BY EO 3249-25-01. THE FOLLOWING STATUS MESSAGES MAY BE DISPLAYED AND A MAINTENACE WRITE UP IS NOT REQUIRED TIRE PRESS, TIRE PRESS SYS"
are common messages and should be omitted from the dashboard dispatcher maintenance notification.
References:
/Users/dgonzalez/Documents/Programming/k4-parser/tests/Unit/DispatcherNotesExtractorTest.php

## 1. Verify reserve fuel configuration

**Goal** — Production fleet records carry the approved reserve fuel values.

**Current implementation** — The reserve fuel migration and `AircraftReserveFuelSeeder` exist but have not been confirmed in production.

**Problem** — Fuel planning depends on reserve values that are not yet verified in production.

**Steps** — Confirm the production fleet records, apply the reserve fuel migration, run `AircraftReserveFuelSeeder`, and verify 777 coverage. Leave the 747 additive unset until approved.

## 2. Verify Flight Plan Brief uploads in production

**Goal** — Flight Plan Brief PDF uploads work reliably on an iPad and in a fresh browser session.

**Current implementation** — `public/offline-fuel-worker.js` and the Livewire upload diagnostics (`LIVEWIRE_UPLOAD_DIAGNOSTICS`) were added to find where uploaded files are lost.

**Problem** — Files were being lost on iPad uploads. The fix has not been checked in production.

**Steps**

- After deploying `public/offline-fuel-worker.js`, open the fuel calculator online on an iPad. Let the worker activate, reload Flight Plan Brief, and retry the PDF. Confirm one uploaded file, one returned path, and the `completion_received` event. If file loss persists, investigate WebKit before changing upload limits.
- Rebuild the configuration and route caches and reload PHP-FPM after deployment. Temporarily enable upload diagnostics and refresh configuration. Check the web request’s `php_sapi`, PHP limits, and effective Nginx limit (20M or 30M).
- In a fresh browser session, verify valid uploads, invalid-file feedback, retry, and repeated uploads. Empty requests should return 422 and completion errors should clear the loading state.

## 3. Fix the Livewire save-state JavaScript test

**Goal** — `tests/JavaScript/crew-bids.test.js` exercises the saved, unsaved and review assertions against the installed Livewire bundle.

**Current implementation** — Lines 7–10 slice `vendor/livewire/livewire/dist/livewire.esm.js` up to `import_alpinejs6.default.magic("wire"`.

**Problem** — The generated variable names change between Livewire builds. The installed build uses `import_alpinejs5`, so the slice includes an ES module export and the VM raises a syntax error before any assertion runs. This is the `reserved dirty alias` failure noted in recent tasks. It was finding P3 of the K4 Bids production readiness review.

**Steps** — Exercise the public behavior without depending on generated variable names. Verify the saved, unsaved and review assertions run.

## 5. Don't force PSM 6 for every document

**Goal** — Page segmentation mode can be set per extraction call.

**Current implementation** — Tesseract runs with `--psm 6` in `ScheduleInputResolver::runOcr()` for schedules and in `PdfImagePageTextExtractor` for Flight Plan pages.

**Problem** — PSM 6 assumes a single uniform block of text. It suits flight plan sections, but schedules with multiple columns or complex layouts may read better with PSM 3 or 4.

**Constraints** — Shares the extractor and cache key with task 4, so do it right after.

## 6. Unified upload

**Goal** — One upload path. The service determines whether a schedule or a flight plan was uploaded.

**Current implementation** — The schedule extractor (`components/extract/form.blade.php`) and Flight Plan Brief (`livewire/flight-plan-brief.blade.php`) each have their own upload, so the user has to choose.

**Problem** — Users must know which tab handles their document before uploading.

**Constraints** — Keep the Extract Schedule and Flight Plan Brief tabs to show cached results. There is no better way to render them yet.

## Flight plan: fuel score: ETOPS points promote
Label the two rows "ETOPS entry" and "ETOPS exit", so they stand out from ordinary waypoints.

# Completed Tasks

Usage: keep only the 5 most recent completed tasks. Add the newest at the top, just below this line.

## Completed: Make OCR resolution configurable

Outcome (2026-12-26). Flight Plan Brief pages render at `OCR_RESOLUTION_DPI` (`services.ocr.resolution_dpi`). The default is still 200 DPI, and values outside 72–600 fall back to 200. Set it to 300 for documents where small text such as registrations, flight numbers or timestamps is misread. The resolution is part of the OCR page cache key (`r{dpi}-gray-psm6`) and the 7-day document text cache key, so text read at one setting is never served at another. Changing the document key causes one re-read of each cached Flight Plan Brief, even text-only ones.

This satisfies the OCR prerequisite for the [Crew Compass iPhone API](docs/PLAN_CREW_COMPASS_IPHONE_API.md). API implementation is pending. Before switching Flight Plan Brief to 300 DPI in production, compare 200 and 300 DPI on a difficult image-only fixture. The private fixtures were unavailable in this checkout. Of 62 focused PHP tests, 59 passed and 3 were skipped because the private fixtures are missing. Pint and Larastan passed.

Commit message `feat: make Flight Plan OCR resolution configurable`

## Completed: Clarify Flight Release schedule presentation

Grouped the departure and arrival methods and reused their parsed UTC times for display and slot comparisons. Raw release values, the departure-date fallback, and slot labels retain their existing behavior. All 26 focused tests passed, along with Pint and Larastan.

Commit message `refactor: clarify Flight Release schedule presentation`

## Completed: Sunday-first K4 Bids days-off calendar

The days-off picker now matches the awards calendar's Sunday-first week. Dates align with weekday headings and keep their UTC labels.

Commit message `fix: start K4 bid days-off calendars on Sunday`

## Completed: K4 Bids default goals

Profile settings now save the user's ordered default goals for new bid lists, including lists created by Sync from K4. Existing lists retain their saved goals. Days off and start city stay with each list. Apply the user default goals migration during deployment.

Commit message `feat: save default K4 bid goals in user profiles`

## Completed: K4 Bids production readiness fixes (P1–P2)

Outcome (2026-12-21). Both P1 and both P2 findings from the production readiness review are fixed. P3 moved to Tasks.

- **Unresolved bids blocked future months.** An uncertain submission now blocks further submissions for the affected month. After rollover, the original attempt remains in the audit trail and the next month can proceed. If Kalitta publishes a newer revision within the same month, use **Check portal report only** on the old attempt. The app records the context change and leaves the original outcome unknown. Check the current choices in Kalitta before starting a fresh comparison.
- **A status check could clear the guard during a send.** The app records the send as active before contacting Kalitta. Reconciliation waits until the send finishes or five minutes have elapsed after an interruption. The recovery check is read-only, and conditional updates prevent a late response from replacing a reconciled result.
- **Sync could overwrite a draft after reading a closed window.** Sync keeps the draft and records the submitted order when the live report says Closed, including when an older Open cache entry survives a failed write.
- **A slow shared refresh could replace newer personal confirmation.** Shared refreshes now record when the read began. The closed-window page prefers the personal check when reads overlap and warns if a shared order may predate a submission. Existing snapshots with no start time remain available as a fallback.

132 focused PHP tests passed, including the rollover, concurrent send, interrupted send, cache failure and overlapping refresh scenarios. Pint and Larastan passed. No live portal operations were performed. Apply the shared snapshot timestamp migration during deployment.

Commit message `fix: harden K4 Bids submission recovery and sync`
