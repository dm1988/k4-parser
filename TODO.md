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

## 4. Make OCR resolution configurable

**Goal** — Difficult documents can be rendered at 300 DPI.

**Current implementation** — `PdfImagePageTextExtractor` rasterizes Flight Plan PDF pages with `pdftoppm -r 200 -gray`. The OCR page cache key includes `r200-gray-psm6`.

**Problem** — 200 DPI is reasonable for many documents, but small text such as aircraft registrations, flight numbers and timestamps can be misread.

**Constraints** — Include the resolution in the cache key so results from different settings are cached separately.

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

# Completed Tasks

Usage: keep only the 5 most recent completed tasks. Add the newest at the top, just below this line.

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

## Completed: Bids: Bid window closed - try sandbox mode

Outcome (2026-12-21). K4 Bids and the submission page show whether the bid window is open, closed or not confirmed. The status comes from the Bid Sheet and is saved per month and fleet each time a user's signed-in K4 check, shared refresh or submission reads it. Without a usable check, the app uses the contract deadline (2100Z on the 16th of the prior month) and labels it as such. Open checks do not outlive that deadline, and an older Closed check from before it counts as not confirmed. While it is closed, K4 Bids hides the lines, preferences and My bid list, and the server rejects changes to them. Submitted bids are listed on the page under the closed notice, from the user's own K4 check or, for a verified employee number, a newer shared refresh. Unless the window is open, users can start a sandbox with a copy of their list and practice submitting. Practice changes are not saved or sent; pay adjustments still save. The K4 sync page is also blocked while the window is closed; if Kalitta reports the close during a sync, the submitted bids are recorded and the saved list is kept. Submission still checks the live status.

The status lives in the cache, so clearing the cache falls back to the contract deadline until the next check. The portal was unreachable during this work, so the status has only been tested against saved Bid Sheet fixtures. The notice was checked in Chrome at two widths in both themes; the full page has not been checked in a browser. The bid and architecture tests, Pint, Larastan and the build passed. The `reserved dirty alias` JavaScript test still fails as before.

Commit message `feat: show the bid window status and add a bid sandbox`

## Completed: Restore a passing full test suite

(2026-12-20) The full suite had 13 failures on `main`.

- `phpunit.xml` now sets `FEATURES_FLIGHT_RELEASE_FOR_ALL_USERS` and `FEATURES_SCHEDULE_EXTRACTOR_DUTY_EXPORT_FOR_ALL_USERS` to `false`. A local `.env` set the first to `true`, which opened the Flight Plan Brief to every user and broke four authorization tests.
- `UserModelTest` now lists the `crew_bid_fleet_preference` fillable attribute.
- An unavailable awards selection in K4 Bids now aborts with 404 instead of throwing `ModelNotFoundException`, so Livewire tests see the 404 that real requests already return.
- The Sail image dated from 2026-07-27, before Poppler was added to `docker/8.4/Dockerfile`. Rebuilding it with `vendor/bin/sail build laravel.test` and recreating the container provided `pdftotext` and `pdftoppm`. That fixed the six award PDF tests and the image-only OCR test.

The full parallel suite passed: 2,046 tests passed and 15 were skipped. Pint passed and Larastan reported no errors.

Commit message: `fix: isolate test feature flags and return 404 for unavailable award reports`
