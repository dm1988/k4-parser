# TODO Usage

- Sections:
  - TODO Usage
  - Product and UI rules
  - Tasks
  - After branch merge tasks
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
## K4 Bids production readiness review (2026-12-21)

**Goal** — Keep live submissions disabled until both P1 findings are resolved. Preserve the audit trail and prevent repeat writes when Kalitta's response is uncertain.

**P1 — An unresolved bid can block all future months.** `ReviewBidSubmission.php:35,73` blocks every review and send for a user with any `unknown` attempt. `SubmitPortalBid::reconcile()` requires the original account and exact portal context, including month and revision. If a timeout occurs just before rollover, the new Bid Sheet can never satisfy that check. The previous attempt stays unknown and the next month's submission is blocked indefinitely. Keep the old outcome unresolved for audit, scope the block to the affected bidding period and provide a documented recovery path for a changed revision. Test a timeout followed by rollover and verify that a same-period retry remains blocked.

**P1 — A status check can clear the guard while a write is still running.** `ReviewBidSubmission.php:81–90,97–108` sets `unknown` before the portal POST. A second tab can immediately reconcile, read the old order and save `not_matched`. That permits another review while the first write is in flight. Either request can also overwrite the other's result. Distinguish an active send from an uncertain outcome, serialize reconciliation with sending, and allow recovery after a worker dies without resending. Test with the first POST paused and assert that a second tab cannot clear the guard or replace the final result.

**P2 — Sync can overwrite a draft after observing a closed window.** `SubmitPortalBid::snapshot()` removes `window_status` from the returned context. `BidWindowStatus::record()` tolerates a failed cache write, and `ImportSubmittedBidList::handle()` then consults only the cache. Before the default deadline, a failed or evicted cache entry can leave sync seeing Open or Unconfirmed despite a live Closed response. Pass the observed state separately to sync and preserve the draft whenever that read says Closed. Test with a failed cache write and a still-readable older Open entry.

**P2 — A slow shared refresh can replace a newer personal confirmation.** `ViewEmployeeBids::all()` timestamps the result after downloading and verifying the report. `BuildSubmittedBids.php:20–34` treats that completion time as the age of the order. A refresh that read the old order before a submission but finished after its personal readback can win and suppress the later-attempt warning. Retain when the shared read began and prefer personal evidence when reads overlap. Test that sequence on the closed-window page.

**P3 — The Livewire save-state test fails before its assertions.** `tests/JavaScript/crew-bids.test.js:7–10` slices the vendor bundle using `import_alpinejs6`. The installed build uses `import_alpinejs5`, so the slice includes an ES module export and the VM raises a syntax error. Exercise the public behavior without depending on generated variable names. Verify the saved, unsaved and review assertions run.

**Verification** — 196 focused PHP tests passed across submission, sync, window status, submitted comparisons and the workspace. Larastan passed. The crew-bids JavaScript suite passed 71 of 72 tests. The P1 and P2 scenarios come from code review and still need regression tests. No live portal operations were performed.

Commit message `docs: prioritize K4 Bids production readiness findings`

## Unified upload

Currently: 2 tabs have 2 different upload points, user has to choose
Goal: Have one unified upload path. Service will determine if a schedule or flight plan has been uploaded.

Cached results: Keep extract schedule and flight plan brief tabs for now. There's not really a better way to render cached results for now.

## Make OCR resolution configurable

You're currently rendering at 200 DPI.
That's reasonable for many documents, but flight schedules can contain small text, especially aircraft registrations, flight numbers, and timestamps.
I would make DPI configurable, with 300 as an option for difficult documents.

## Don't force PSM 6 for every document

Your current command:

```php
[
    $tesseract,
    $imagePath,
    'stdout',
    '--psm', '6',
]
```

PSM 6 assumes a single uniform block of text.
That can be effective for flight plan sections, but schedules with multiple columns or complex layouts may benefit from PSM 3 or 4.
I'd make page segmentation mode configurable per extraction call.

# After branch merge tasks

## Verify reserve fuel configuration

Confirm the production fleet records, apply the reserve fuel migration, run `AircraftReserveFuelSeeder`, and verify 777 coverage. Leave the 747 additive unset until approved.

## Verify Flight Plan Brief uploads in production

- After deploying `public/offline-fuel-worker.js`, open the fuel calculator online on an iPad. Let the worker activate, reload Flight Plan Brief, and retry the PDF. Confirm one uploaded file, one returned path, and the `completion_received` event. If file loss persists, investigate WebKit before changing upload limits.
- Rebuild the configuration and route caches and reload PHP-FPM after deployment. Temporarily enable upload diagnostics and refresh configuration. Check the web request’s `php_sapi`, PHP limits, and effective Nginx limit (20M or 30M).
- In a fresh browser session, verify valid uploads, invalid-file feedback, retry, and repeated uploads. Empty requests should return 422 and completion errors should clear the loading state.

# Completed Tasks
Usage: only keep 5 most recent completed tasks. Newest completed tasks go to top of list.
## Completed: Bids: Bid window closed - try sandbox mode

Outcome (2026-12-21). K4 Bids and the submission page show whether the bid window is open, closed or not confirmed. The status comes from the Bid Sheet and is saved per month and fleet each time a user's signed-in K4 check, shared refresh or submission reads it. Without a usable check, the app uses the contract deadline (2100Z on the 16th of the prior month) and labels it as such. Open checks do not outlive that deadline, and an older Closed check from before it counts as not confirmed. While it is closed, K4 Bids hides the lines, preferences and My bid list, and the server rejects changes to them. Submitted bids are listed on the page under the closed notice, from the user's own K4 check or, for a verified employee number, a newer shared refresh. Unless the window is open, users can start a sandbox with a copy of their list and practice submitting. Practice changes are not saved or sent; pay adjustments still save. The K4 sync page is also blocked while the window is closed; if Kalitta reports the close during a sync, the submitted bids are recorded and the saved list is kept. Submission still checks the live status.

The status lives in the cache, so clearing the cache falls back to the contract deadline until the next check. The portal was unreachable during this work, so the status has only been tested against saved Bid Sheet fixtures. The notice was checked in Chrome at two widths in both themes; the full page has not been checked in a browser. The bid and architecture tests, Pint, Larastan and the build passed. The `reserved dirty alias` JavaScript test still fails as before.

Commit message `feat: show the bid window status and add a bid sandbox`

## Completed: Clean up merged branches

Outcome (2026-12-19). Deleted nine merged local branches and 14 merged branches on GitHub. The pay-audit documentation branch had merged into `pilot-flight-lifecycle`. Pruned 14 additional tracking references for branches that were already absent from GitHub. Verified the remaining refs against GitHub and retained the branches involved in open pull requests.

Commit message `docs: record merged branch cleanup`

## Completed: Crew bid prediction priority 6 — Monte Carlo forecasting

Outcome (2026-12-16). Added an uncalibrated closing forecast beside the current hold. Known bids stay fixed. Each matched, eligible senior without a bid samples a submitted order from the 10 bidders nearest in seniority. A queued job runs 500 seeded scenarios. Results are cached by a hash of capacities, senior bids, outstanding seniors, the viewer's order and the model version. The forecast shows qualitative bands instead of percentages until it has been calibrated against awards. Scenarios count as unknown when a choice outside the package decides the result. Unresolved senior ranks are reported but not modeled. Late revisions and historical behavior (priority 7) are not modeled yet. Requires the monthly bid list import.

Commit message `feat: forecast the closing bid hold with Monte Carlo scenarios`

## Completed: Resolve monthly bid Pint failures

Pint corrected argument spacing in the monthly bid prediction test. The monthly bid list service already matched Pint’s formatting rules.

Commit message `style: fix spacing in monthly bid prediction test`

## Completed: Resolve Larastan warning in the remember-token setter

Documented that `User::setRememberToken()` accepts mixed input because the device token provider can pass non-string values to Laravel’s fallback. The setter still clears the token for empty or invalid values.

Commit message `fix: document accepted remember-token values for Larastan`

## Completed: Monthly bid list uploads and portal import

Outcome (2026-12-16). The package upload dialog accepts the monthly workbook alongside the package documents. Admins can also upload it from an existing package. Both worksheet headings must match the package month, and the two rosters save together. Filament shows import status by month and fleet. The portal imports any missing rosters when the workbook is available, including for packages already imported.

Commit message `feat: import monthly bid lists from package uploads and CrewBids`

## Completed: Crew bid prediction priorities 1–5

Outcome (2026-12-16). Added monthly roster import, senior coverage, current hold and fallback warnings, and encrypted 90-day history with change explanations. The dated pilot list still governs allocation. Unmatched and conflicting monthly ranks remain unresolved. Import each fleet with `vendor/bin/sail artisan crew-bids:import-monthly-list "storage/app/private/Bid_Packages/January 2027 Bid List.xlsx" 2027-01 777 --no-interaction`. Add `--dry-run` to preview counts.

Commit message `feat: show monthly bid coverage, current holds, fallback risk and projection changes`

## Completed: Document January 2027 bid prediction movement

Outcome (2026-12-16). Recorded the F37 to F19 projection change, receipt comparison and proposed forecasting improvements in `docs/BID_PREDICTION_PERFORMANCE.md`. The January award remains unconfirmed.

Commit message `docs: record January 777 FO prediction movement and forecasting plan`

## Completed: General subscription model

- [x] Documented the proposed paid service and interactive free preview in [Subscription model](docs/SUBSCRIPTION_MODEL.md).
- Commit message: `docs: outline the K4 Parser subscription and free preview`
Usage: append most recent completed items to the top, just below this line. Retain up to 5 completed H2 tasks.

## Completed: Restore a passing full test suite

(2026-12-20) The full suite had 13 failures on `main`.

- `phpunit.xml` now sets `FEATURES_FLIGHT_RELEASE_FOR_ALL_USERS` and `FEATURES_SCHEDULE_EXTRACTOR_DUTY_EXPORT_FOR_ALL_USERS` to `false`. A local `.env` set the first to `true`, which opened the Flight Plan Brief to every user and broke four authorization tests.
- `UserModelTest` now lists the `crew_bid_fleet_preference` fillable attribute.
- An unavailable awards selection in K4 Bids now aborts with 404 instead of throwing `ModelNotFoundException`, so Livewire tests see the 404 that real requests already return.
- The Sail image dated from 2026-07-27, before Poppler was added to `docker/8.4/Dockerfile`. Rebuilding it with `vendor/bin/sail build laravel.test` and recreating the container provided `pdftotext` and `pdftoppm`. That fixed the six award PDF tests and the image-only OCR test.

The full parallel suite passed: 2,046 tests passed and 15 were skipped. Pint passed and Larastan reported no errors.

Commit message: `fix: isolate test feature flags and return 404 for unavailable award reports`

## Completed: Architecture tests for naming and layer boundaries

(2026-12-19) Added PHPUnit architecture tests in `tests/Unit/Architecture` instead of Pest. Installing Pest 4 would have added 13 dev packages and downgraded PHPUnit from 12.5.37 to 12.5.33, so it was declined. A test-only reader uses `nikic/php-parser`, which PHPUnit's code coverage already requires, to parse `app/` without booting Laravel. It resolves fully qualified names, types, inheritance, traits, attributes, `::class` references and class imports. Imports also cover types that appear only in docblocks.

- Naming: PSR-4 path and case, enums, Eloquent models, controllers, the Request, Policy, Mapper and Presenter suffixes, public `handle()` on Actions, and final readonly ValueObjects.
- Layering: DTOs, ValueObjects and Enums; Services and Mappers; Flight Plan extractors; and View Models and Presenters. Each rule fails if its scope matches nothing, and no exceptions remain.
- Fixed the existing violations without changing behavior:
  - `CrewBidsPageDataFactory` is now the `BuildCrewBidsPageData` Action.
  - `CrewBidsPageData` moved to `App\View\Models` and carries `BidPackageSummary` and `BidPackageDraftPreview` DTOs from the new `BidPackageMapper` instead of `BidPackage` models.
  - The Blade views read the DTO fields and link to packages by ID.
  - `CrewBidContextOptions` takes package summaries and award report periods.
  - The submitted bid comparison queries moved to the `BuildSubmittedBidComparison` Action. `SubmittedBidComparisonViewModel::fromSubmitted()` now only calculates the rows.
  - `AwardedBidSchedule` and `BidAwardsPageData` return `Flight` DTOs, and the Livewire component builds the flight cards.
  - `CrewBidLineId` is readonly.

Temporary probes for a misnamed Mapper, a fully qualified `\App\Models\User` in a DTO, a mutable ValueObject and a namespace case mismatch each failed with the class and rule named, and were then removed. Sail ran the 18 architecture tests, normally and in parallel, together with the 38 crew-bid feature files. Of the 742 tests, 729 passed. The 7 failures and errors were the same before the change: five award upload tests, one award PDF test that needs `pdftotext`, and `CrewBidsTest::test_saved_fleet_opens_its_own_package_and_lists_only_that_fleet`, which also fails alone. A root-owned `livewire-tmp` folder left over from 2026-12-14 was deleted so the upload tests could run. The flight card and ValueObject tests passed. The pre-commit hook runs Larastan on whole staged files, which exposed older errors in the touched crew-bid tests. Those were fixed: missing `initialized` preference keys, Livewire assertion chains split where Larastan loses the type, and the submitted-bid queue fake. `ParseBidAwards` now documents its awards keys as `int|string`, because PHP stores numeric crew IDs as integer keys. Pint passed and Larastan reported no errors. The pages have not been checked in a browser.

Commit messages: `test: enforce application naming and layer boundaries`, `refactor: keep crew-bid page assembly within layer boundaries`

## Completed: Record K4 Bids usage

(2026-12-15) The app counts K4 Bids page loads and workspace saves per user and UTC day. The admin dashboard shows active users, opens, saves and K4 submissions for the last 30 days. Line choices and preferences are not recorded, and a failed count never blocks a save. Counting starts at deployment, while K4 submissions come from existing records.

Run the `create_crew_bid_usages_table` migration when deploying. Sail passed seven new tests and the related bid tests that can run locally. Three award PDF tests need `pdftotext`, which the container lacks. The count was checked on MySQL. Pint passed, and Larastan reported only the existing `User.php` finding.

Commit message: `feat: record K4 Bids usage for admins`

## Completed: Stop iPhone swipes from reordering My bid list

(2026-12-15) Livewire checks for drag handles once, so a list that started empty made whole rows draggable and blocked scrolling. The list now names its handle, and touch needs a 250 ms hold on the handle before a drag starts. Move, Up, Down, Position, Remove and the handle are at least 44 by 44 px, and touch devices show a short hint.

Simulated iPhone touches in headless Chrome reproduced the reorder and confirmed the fix on the rendered drawer. It has not been tested on a physical iPhone. Sail passed 128 focused tests, and Pint and the frontend build passed. The `reserved dirty alias` JavaScript test still fails as before.

Commit message: `fix: keep iPhone swipes from reordering the bid list`

## Completed: Make bulk add reflect unselected matches

(2026-12-15) The header and My bid list actions show how many matching lines are not yet selected. They are disabled and show All N matches already added when nothing is left to add, or No matches to add when the filters return nothing. Phone widths show a shorter visible label with the full text for screen readers. Existing choices keep their order.

Sail passed the focused crew-bid tests, and Pint and the frontend build passed. Larastan reported the existing `User.php` line 180 finding. The JavaScript test for the `reserved dirty alias` still fails while loading the installed Livewire bundle. The layout has not been checked in a browser.

Commit message: `feat: show unselected match counts on bulk add`
