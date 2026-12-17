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
## feat: schedule validity

### Goal

Show advisory warnings and cautions beside affected Schedule Extractor results. Help a crewmember identify the duty or rest interval to review, the applicable limit, and any missing evidence. Keep extraction and calendar downloads available. Planning is complete. Implementation remains open.

### Current implementation

`TripInformationParser` recognizes `1IN7` as a separate event. `DutyEventType` distinguishes flight duty, deadhead, training, R1, R2, R4 and general duty, but lacks R3. `JcaScheduleProcessor` merges parsed sources, filters calendar events, then enriches airports. `BuildScheduleResult` assigns download IDs. `ScheduleExtractor` restores cached results through `ExtractPageViewModel` and renders `x-extract.result`.

### Problem

A filtered flight list can hide intervening duty. A trip PDF can omit adjacent days, and hotel bookings do not establish when a room was assigned. Neither a blank interval nor a `1IN7` label proves the crewmember received uninterrupted rest. A complete legality determination also depends on applicable regulations, actual events and exceptions outside the upload.

### Source and scope

Use Part I of `storage/app/private/CBA/2021_CKS CBA_Final.pdf` for this pilot schedule review. Its SHA-256 matches the companion `Kalitta_CBA_Agent_Guide.md`. Page numbers below are PDF pages. The guide is a locator. Verify the agreement and amendments applicable to the schedule date before release. Under §18.A (143), the stricter contractual or FAR maximum governs. Keep FAR checks explicitly unevaluated until the operating rules and effective versions are verified. Never certify a schedule as legal.

### Proposed checks

| Check | Decision and evidence |
| --- | --- |
| Duty boundaries · §§2, 18.B, 19.D/G (24, 143–144, 151–152, 154–155) | Keep scheduled and actual times separate. Actual duty starts at report or earlier required nonlocal hotel travel. For operating flights use the later of final block-in plus 30 minutes and company release. Normal domestic/international report offsets of 1/2 hours are estimates only. Distinguish assigned deadhead from commuting and apply travel exceptions. |
| One-in-seven · §§2, 18.E.1, 18.G.3 (24, 147, 149) | Slide by one UTC calendar Day across every seven consecutive Days, including month boundaries. In each midnight-to-midnight window find a continuous 24 hours free of **all** duty, including across midnight. Merge overlapping duty before measuring gaps. Check explicit 1IN7 spans for interruption or short duration. An unmarked gap can show opportunity only. Never assign rest retroactively or infer notice of a move. Flag incomplete edge coverage once. |
| Minimum rest · §§17.L.1.a, 18.D (137–138, 146–147) | Start at the earlier of company check-in plus 45 minutes or receipt of the next assignment after check-in, never before room assignment. Measure to required report. For international duty of ≤18, >18 through 20, >20 through 24, or >24 hours require 11, 13, 14 or 18 consecutive hours respectively, subject to the augmented-crew issue below. Check the entire pairing including deadheads. Domestic-only pairings use applicable FARs. Domestic means the contiguous 48 states and DC. |
| Pre-duty rest and changes · §18.E–F (147–149) | Check the 10 hours immediately before scheduled or rescheduled report for conflicting duty. Minimum, pre-duty and one-in-seven rest may overlap. For changed reports or interruptions, require evidence of positive contact, timing, release versus hotel duty, permitted contact and any waiver before resetting a clock. |
| Duty limits · §18.C (144–146) | For operating duty alone or after deadhead, scheduled maxima are 14/17 hours for basic/standard crews. Extensions to 16/19 require concurrence. Account for requested extra rest rounded up per extension hour. For operating then deadhead, check total limits of 18/20 separately from operating-duty limits of 14/17 and conditional 16/19. For 4+ augmented crews check 24 scheduled, conditional 26, and two captains when operating duty exceeds 20 hours or assignments exceed two legs. Require verified complement at departure. |
| Reserve · §§17.Q, 25.A–D (141–142, 195–200) | Standalone R1–R3 require 8 hours domestic or 11 international afterward. Standalone R4 requires 8. R3/R4 to flight require 12 hours before report. Route other follow-on assignments through the relevant §25 branch. Check protected rest conflicts even for short R1–R3 assignments. Avoid a blanket four-hour minimum. Preserve unknown reserve codes for review. |

**Interpretations requiring review.** §18.D.1 points to a missing §17.E.2.a.(i) on PDF 131. Retain the parallel §17.L.1.a citation. §18.C.3.b states 18 hours of rest for augmented crews while §18.D.2.d ties that tier to duty over 24 hours. §18.C.4 allows a 22-hour deadhead-only case for release into days off away from base while §19.D.2 states 20 hours with extension language. Report a caution where the outcome depends on these differences, missing approvals or a case-specific agreement. Treat training-specific rest (§16.F, 107), fatigue and equipment suitability (§18.G.4–5, 150) as outside the initial automated checks.

### Implementation plan

1. Audit roster and trip fixtures for coverage, duty IDs, report/release, assignment, hotel, pairing and crew evidence. Preserve original source, time basis and confidence. Group legs into duty periods for the same crewmember, reconcile duplicates and retain conflicting evidence. Keep unknown spans distinct from verified time off.
2. Evaluate the merged, unfiltered timeline in a schedule service before event selection. Resolve required geography independently of display enrichment. Keep findings in versioned result metadata keyed to source events and UTC intervals, independent of download IDs. Preserve findings through cache reloads and treat older results as unevaluated.
3. Show **Warning** for a supported rule conflict and **Caution** for a possible conflict or missing facts. Include the rule, UTC range, observed and required durations, shortfall and what to verify. For example, “One-in-seven warning · longest break 23 h 59 min · 1 min short · §18.G.3”. Group overlapping findings, link to affected rows and summarize hidden or unassessable periods above the list. Use text and icons with accessible details. Keep calculations out of Blade and findings out of ICS.

### Acceptance and focused verification

- Exercise 23:59 versus 24:00 free, split gaps, interrupted 1IN7, a failing second sliding window, UTC year rollover, partial uploads and hidden reserve duty.
- Test exact duty thresholds and one minute above each, delayed room assignment, early reassignment, overlapping rest, domestic-only versus mixed pairings, crew and deadhead order, reserve transitions and missing exceptions. Unknown evidence must never produce a pass.
- Verify merged roster/trip duplicates, failed files, filters and cached results preserve the same assessment without duplicated alerts or changed downloads. At implementation run focused rule and extractor tests, Pint for PHP edits and Larastan once.

**Suggested commit message** `docs: plan CBA schedule validity checks and extractor warnings`

## Unified upload

Currently: 2 tabs have 2 different upload points, user has to choose
Goal: Have one unified upload path. Service will determine if a schedule or flight plan has been uploaded.

Cached results: Keep extract schedule and flight plan brief tabs for now. There's not really a better way to render cached results for now.

## Plan: Pest architecture tests

### Goal

Add fast architecture tests for established naming conventions and dependency boundaries. Keep the existing PHPUnit unit and feature classes, and catch structural regressions without booting Laravel, accessing the database, or making network requests.

### Current implementation

- `composer.json` requires PHPUnit `^12.5.12`; the installed version is 12.5.34. Pest and its architecture plugin are not installed. The existing Composer allowance for `pestphp/pest-plugin` permits plugin execution but does not install Pest.
- `phpunit.xml` discovers `tests/Unit` and `tests/Feature`. CI runs `php artisan test --compact --parallel`; the installed Collision test command switches to Pest when Pest is available. Sail already supports `vendor/bin/sail pest`.
- The application has Actions, DTOs, Enums, Mappers, ValueObjects, domain services, infrastructure services, and View Models/Presenters. Existing model-convention and Eloquent-guardrail tests verify runtime behavior; they do not enforce namespace dependencies.
- Naming has intentional variations: Actions expose `handle()`, DTOs include `Flight`, `DutyEvent`, `AirportResolution`, and the abstract `ExtractedEventDTO`; View Models include a factory and `FlightPlanPageData`. DTOs are not uniformly final/readonly, while current ValueObjects are final/readonly.

### Problem

Naming and layer boundaries can drift without a test failure. A blanket preset would impose conventions the project does not follow, and overly broad dependency bans would reject legitimate PDF/OCR, airport lookup, and presentation behavior.

`AGENTS.md` currently says all tests must be PHPUnit classes and Pest tests must be converted. Its dependency rule also requires approval before adding packages. This planning task does not authorize installation or change those rules.

### Planning outcome: installation and coexistence

- **Does Pest need to be installed?** Yes, to use Pest's `arch()` API. For this PHPUnit 12 project, evaluate `pestphp/pest:^4`; its architecture plugin is included as a dependency, so a separate architecture-plugin requirement is unnecessary. Generic installation instructions now describe Pest 5; do not adopt that major without reviewing its PHPUnit and PHP requirements. [Pest installation](https://pestphp.com/docs/installation), [Pest 4 dependency metadata](https://github.com/pestphp/pest/blob/4.x/composer.json).
- **Can it run alongside the existing suite?** Yes. Pest builds on PHPUnit and can run existing PHPUnit classes; conversion is unnecessary. Use Pest for architecture tests and retain current behavioral test classes. Verify discovery and the existing parallel runner after installation. Plain PHPUnit is not the runner for Pest `arch()` files. [PHPUnit migration guide](https://pestphp.com/docs/migrating-from-phpunit-guide).
- **Version resolution needs review.** The inspected Pest 4 branch restricts its PHPUnit patch version to 12.5.33, below the installed 12.5.34. Released package constraints may differ. Inspect a Composer dry run and review any proposed downgrade or other package changes before installation; PHP/major-version compatibility alone is insufficient.
- **Prerequisite for implementation:** explicitly authorize the development dependency and a narrow exception permitting Pest architecture tests, while retaining PHPUnit class tests elsewhere. If retaining the current rules is preferred, use PHPUnit classes for these rules instead; naming checks can use reflection, while dependency checks need reliable source analysis. Pest is optional for the architectural goal.

### Proposed implementation

1. Confirm Sail is available. After the prerequisite decisions, resolve a compatible Pest 4 release through Sail with a Composer dry run and review the dependency delta. Preserve the PHPUnit requirement where compatible. Initialize only the necessary Pest configuration; do not convert existing tests or install Drift, browser, or Livewire plugins for static architecture checks.
2. Put `NamingTest.php` and `LayeringTest.php` under `tests/Unit/Architecture`, which the existing Unit suite already discovers. Keep architecture tests independent of `Tests\TestCase`, `RefreshDatabase`, and global Laravel hooks. Check any generated `tests/Pest.php` configuration so it does not rebind existing tests or boot Laravel for architecture files.
3. Audit each proposed rule against the current source, then implement the naming and dependency rules below. Use recursive namespace discovery so new classes are covered automatically. Keep exceptions limited to exact classes with a stated reason; report unexpected violations before deciding on production refactors.
4. Verify source analysis detects actual dependencies, including fully qualified references, type declarations, inheritance, and trait use; avoid import-only regex checks. Static class rules do not prove absence of dynamic container lookups, runtime I/O, or logic inside Blade. Keep behavioral tests and Larastan responsible for their existing concerns.
5. Confirm architecture files are included by the normal runner and existing CI command. Use the focused architecture command locally; avoid a second CI invocation that runs the same architecture tests twice. Update this entry with implementation outcomes and validation counts.

### Initial rules

| Scope | Rule | Existing allowances |
| --- | --- | --- |
| Application declarations | Namespace and declaration names match PSR-4 paths and case. Enums are enums; Models extend Eloquent Model; Controllers extend the application Controller except the base Controller itself. | Reuse current Laravel/Filament structure. |
| Names | Requests end in `Request`, Policies in `Policy`, Mappers in `Mapper`, and Flight Release Presenters in `Presenter`. Actions expose public `handle()`. ValueObjects remain final/readonly. | Policy concern traits are excluded from the class suffix rule. No universal DTO/View Model suffix, Action suffix, `__invoke()`, or application-wide final/readonly rule. |
| DTOs, ValueObjects, Enums | No dependencies on Actions, application Models, Services, Http, Livewire, Filament, or View namespaces. | Allow other data types, enums, exceptions, PHP interfaces, Carbon, and Laravel support utilities already in use. |
| Domain parsing/services, Mappers, Infrastructure | No dependency on Http Controllers/Requests, Livewire, Filament, or View classes. | Services may use Models, lookup clients, cache, logging, PDF/OCR, and framework contracts. Do not ban all framework dependencies. |
| Flight Plan parsing | Preserve the direction toward data types and extraction helpers; prevent presentation dependencies. | `FlightCrewExtractor` legitimately uses `Schedule\Extractor\CrewListParser`. PDF/text and route extractors have legitimate I/O/cache/lookup dependencies. Do not assume every extractor is pure. |
| View Models and Presenters | No dependency on Models, extraction Actions, Infrastructure, lookup clients, or document extractors. | Allow DTOs, ValueObjects, Enums, presentation helpers, and the existing `RoutePresenter` dependency on `FlightTypeClassifier`. Actions may build View Models, as `BuildFlightPlanPageData` already does. |

Use targeted expectations rather than blanket presets, strict-types requirements, line-count limits, or an invented repository layer. [Architecture expectations](https://pestphp.com/docs/arch-testing).

### Acceptance and validation for implementation

- Naming and layering violations identify the offending class and rule. Newly added classes are discovered, and a rule fails if its intended scope unexpectedly matches no declarations.
- Demonstrate failure for a deliberate naming violation and a forbidden dependency, then restore the valid source. Include a fully qualified dependency case to catch checks that only inspect imports. Keep any checker fixtures within the test suite and outside application discovery.
- Run `vendor/bin/sail pest --compact tests/Unit/Architecture`, then focused existing PHPUnit files through `vendor/bin/sail artisan test --compact`, including a DTO test and an existing Livewire lifecycle test. Verify the normal runner discovers the architecture files and review the parallel runner without running the entire suite at this checkpoint.
- Run Pint after PHP changes and Larastan once at final integration. Record results here. No packages, test files, configuration, or application code changed during planning; executable validation remains for implementation.

Planning commit message: `docs: plan Pest architecture tests and adoption constraints`

Implementation commit message: `test: enforce application naming and layer boundaries`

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

## Completed: Show hold projections in My bid list

(2026-12-15) My bid list labels the Likely hold and Projected unavailable choices. Browser cards show a visible Projected unavailable label instead of dimming. Bid order and prediction logic are unchanged. The layout has not been checked in a browser.

Commit message: `feat: label hold projections in the bid list and line browser`
