# K4 Extractor Project Context

This file describes the product and codebase so contributors can make decisions with the same shared context. `AGENTS.md` remains the source of truth for working rules, and `TODO.md` remains the source of truth for current priorities and implementation outcomes.

## Product identity

- **Application:** K4 Extractor
- **Umbrella brand:** Crew Compass
- **Product category:** Aviation workflow tools for flight crews
- **Primary promise:** Turn operational documents into useful, reviewable information without making crew members re-enter it manually

Use **K4 Extractor** when referring to this repository or application. Use **Crew Compass** for the broader customer-facing brand. Do not infer an airline name or expand “K4” unless the product owner supplies approved wording.

## Users and jobs to be done

The primary user is a flight crew member working from schedules, flight releases, and monthly bid packages, often on a phone or iPad. They need to:

- **Plan the month:** compare bid lines against personal priorities, rank them, submit the bid, and see what was awarded.
- **Manage the schedule:** turn Jeppesen Crew Access data into reviewable flights, duties, layovers, and hotels, then export them to a calendar.
- **Prepare the flight:** get from a flight release PDF to the values each preflight task needs, without searching the document.
- **Operate the flight:** track fuel against the plan, including without a connection, and record delay times for reporting.

Across all of these, they need to finish quickly, see where data is missing or uncertain, and keep their documents, credentials, and bids private.

Administrators use Filament to manage users, reference data, bid packages, and awards, and to review usage and processing metrics.

## Core workflows

Each workflow has its own feature flag and entitlement gate. Treat them as separate products when changing access, metrics, billing, or navigation.

### Schedule Extractor

Turns a schedule into calendar events.

1. Accept a PDF, one or more screenshots, or pasted schedule text.
2. Read selectable text from PDFs and use OCR for screenshots.
3. Parse and merge the sources into typed events. If some files fail, keep the usable results and report the failures.
4. Enrich supported airports outside Blade views.
5. Cache the result temporarily under a parse key scoped to the current session and user.
6. Present event cards for review and export the full schedule, a single event, or an eligible flight-duty block as iCalendar data. Duty export has its own gate.

### Flight Plan Brief

Turns a flight release PDF into a task-by-task preflight brief.

1. Accept one PDF and store it temporarily. Read its text, using OCR for image-only pages.
2. Build and save the structured brief, then delete the stored PDF whether extraction succeeds or fails. Extracted text stays in the application cache for a limited time.
3. Open on Overview, with separate pages for maintenance, envelope, flight init, FMS, slot times, fuel, ETOPS, weather, weight and balance, delay reporting, and dispatcher notes. `FlightPlanTask` is the source of truth for the task list.
4. Mark data that is not present in the release separately from data that is not supported yet.

Each user has one current brief. A new release replaces it, including any ramp fuel the pilot entered.

Two parts extend beyond the brief:

- **Offline fuel calculator:** opened online first, then usable without a connection to compare actual fuel and times with the plan.
- **Delay reporting:** saves UTC observations as they are entered and produces report text. Delay history is separate from the current brief.

### K4 Bids

Supports the monthly bid from package to award. Access is granted per user.

1. Administrators import and publish a bid package for a month and fleet.
2. The crew member chooses a seat and fleet, sets goals and days off, and filters and compares lines.
3. They build a private, ordered bid list. Goals and filters help find lines but never reorder the saved list.
4. Predictions estimate which lines they may hold. Present these as estimates, never as expected awards.
5. When submission is enabled, the crew member reviews the exact replacement against the Kalitta portal and confirms it before anything is sent. If the outcome is unknown, check the portal report before trying again.
6. When bidding closes, the saved list locks. Sandbox mode allows practice on a copy without changing the saved list or submitting a bid.
7. Published awards show the assigned line and crew on a calendar, with iCalendar and PDF export.

Saving a list in the app does not submit it to Kalitta. Keep the two states distinct in UI copy. Portal passwords are used only for the requested operation unless the crew member saves them in the optional encrypted vault, which must be unlocked for each session.

See `docs/CREW_BIDS.md` for remaining bid work and `README.md` for credential handling and workers.

## Domain language

- **Schedule / roster:** A crew member's assigned operational events over a period of time.
- **Flight:** A flying segment with origin, destination, scheduled times, and optional aircraft and crew data.
- **Duty:** The broader work period that may contain one or more flight segments.
- **Deadhead:** Work-related travel as a passenger rather than operating crew.
- **Layover:** Ground time between duty periods, potentially including hotel information.
- **Local times:** Flight or duty boundaries shown in their relevant local time zones.
- **Flight plan / flight release:** An operational document containing route and supporting dispatch information.
- **ICAO route:** The normalized route string presented for operational use.
- **iCalendar / ICS:** The downloadable calendar representation of parsed events.
- **IATA / ICAO codes:** Airport or airline identifiers. The configured schedule defaults are `K4` and `CKS`.
- **Parse key:** The opaque identifier used to resolve a cached extraction result.
- **Download ID:** **Parsing Hash / Event Sequence ID / Telemetry Payload Key** — The opaque, unique database key generated by the ingestion engine to index and trace a raw telemetry event frame.
- **ACARS** **AIRCARS / Downlink / Datalink Message System** — Aircraft Communications Addressing and Reporting System; the digital datalink radio and satellite communications system used for transmitting short, automated operational messages between aircraft and ground stations.
- **FMS:** **Flight Management Computer / FMC System** — Flight Management System; the integrated avionics computer that automates flight planning, navigation, trajectory optimization, and performance calculations.
- **ETD:** **Estimated Off-Blocks Time (EOBT) / Planned Out-Time / Scheduled Departure Baseline** — Estimated Time of Departure; the predicted UTC time an aircraft will disconnect from gate power, push back, and begin taxiing.
- **ACARS INIT DATE:** — The exact UTC date when Takeoff and Landing Performance Report (TLR) calculations were computed and initialized via datalink.
- **Recall Number:** **Release Index / Flight Plan Amendment Number / Dispatch Release Revision** — The sequential version number assigned by Flight Dispatch to pull down and verify a specific iteration of the operational flight plan (OFP).
- **Envelope** - The physical file envenlope that gets mailed to company HQ. Documents included are flight release, fuel slips, w&b, notoc, security sheets. Flight info must be written on the face of the envelope.
- **Route** - The complete defined trajectory or flight path connecting an origin to a destination. Composed of SIDs, airways (Victor/Jet routes), Area Navigation (RNAV) legs, and STARs.
- **Waypoint** - A specific 2D/3D geographical coordinate point (latitude/longitude) used for navigation. Identified by a 5-letter name (e.g., KORD, FIXIT), RNAV fix, VOR/NDB, or lat/long coordinates. Serves as a reporting point, turn point, altitude/speed constraint marker, or leg transition.
- **Takeoff and Landing Report / TLR** - A Takeoff and Landing Report (TLR) is a detailed document generated for flight crews and dispatchers that provides aircraft performance calculations tailored to specific flight conditions, airport environments, and weight parameters.
- **Core data** - The normalized flight identity, schedule, route, aircraft, airport, and other foundational fields shared across supported flight-plan workflows. “Core data ready” means these established typed values are available to the task without adding speculative parsing.
- **Confirmed fixtures** - Sanitized, representative source-document samples whose expected fields, units, layouts, variants, and important edge cases have been verified. A task awaiting confirmed fixtures must not invent a parser, calculation, warning, or operational status from assumptions.
- **Source-backed** - Extracted or displayed information that can be traced to a confirmed value in the source document or fixture. Source-backed values may be normalized or formatted for presentation, but their meaning must not be inferred, expanded, or assigned an operational status without a documented rule.
- **General Declaration / GENDEC** - A General Declaration (GENDEC) is an official international aviation and customs document required by border control, immigration, custom, and public health authorities when an aircraft arrives in or departs from a foreign country.
- **Domestic Flight** - A flight that operates entirely within the sovereign territory and airspace of a single country, departing and landing at airports located in the same nation without crossing or clearing international customs boundaries (e.g., PANC to CONUS, or Hawaii to CONUS).

**International Flight** - A flight where the departure airport and arrival airport (or intermediate technical/operational stops) are located in different sovereign countries or territories, requiring clearance through international customs, immigration, and agricultural control authorities (e.g., PANC to NRT, or CONUS to YVR).

### Bidding terms

- **Bid package** - The published lines, trips, and overview for one month and fleet. Corrections arrive as a new revision.
- **Bid line** - A month of assigned flying or reserve that a crew member bids for as a unit.
- **Pairing / trip** - A linked sequence of flights and duties within a line. It can continue past the end of the month.
- **Reserve line** - A line of reserve duty instead of scheduled flying.
- **Seat** - The position being bid: Captain (`CA`) or First Officer (`FO`).
- **Bid period** - The month a package covers.
- **Bid window** - The time Kalitta accepts bids for a period and fleet. The app shows it as open, closed, or unconfirmed.
- **Bid list** - The crew member's private, ordered choices saved in the app. It is not a submitted bid.
- **Submitted bid** - The ordered choices recorded by the Kalitta portal.
- **Shared bids** - Submitted bids of other crew members, read from the portal and used for predictions.
- **Seniority** - A pilot's position on the imported seniority list. Predictions assign lines in this order.
- **Current hold** - The first line in the crew member's bid order that is projected to be available after more senior bids. It is a projection and can change until bidding closes.
- **Award** - The line assigned in the published awards report. Only an award confirms the result.
- **Published line guarantee** - The credit published for a line in the package. It is not a personal pay calculation.
- **Base pairing credit** - The total published credit of a line's pairings. It can differ from the line guarantee.
- **Carry-in / transition days** - Days when a trip continues into the next month.

Prefer these established terms in UI copy, class names, tests, and documentation. Do not introduce near-synonyms when an existing term is accurate.

## Architecture map

- `app/Livewire/ScheduleExtractor.php` owns the interactive schedule extraction state and authorization boundary.
- `app/Services/Schedule/` contains source resolution, parsing, airport resolution, and enrichment.
- `app/Livewire/FlightPlanBrief.php` owns flight release upload, the current brief, and task navigation. `FlightDelayForm.php` handles delay reporting.
- `app/Services/FlightPlan/` contains flight-plan text extraction, field parsing, and calculations.
- `resources/js/` and `public/offline-fuel-worker.js` contain browser behavior, including the offline fuel calculator.
- `app/Livewire/CrewBids.php` owns the bid workspace. `CrewBidPredictions.php` presents predictions.
- `app/Services/CrewBids/` contains package and award parsing, line browsing, pay estimates, predictions, portal access, and the credential vault.
- `app/Http/Controllers/` handles exports, bid submission and sync, the credential vault, delay history, and the offline calculator page.
- `app/Jobs/` runs portal bid checks and closing-bid forecasts in the background.
- `app/Services/Infrastructure/` stores extraction results and records extraction requests.
- `app/Services/Calendar/` and `app/Exports/` build calendar payloads and events.
- `app/Actions/` coordinates reusable application workflows.
- `app/DTOs/` and `app/ValueObjects/` carry parsed domain data.
- `app/View/Models/` and `app/View/Presenters/` convert domain data into display-ready values.
- `resources/views/components/` contains reusable Blade UI.
- `resources/views/livewire/` contains Livewire presentation.
- `app/Filament/` contains administrative resources and metrics, including bid package and award management.
- `tests/Feature/` covers HTTP, Livewire, components, authorization, and integration behavior.
- `tests/Unit/` covers parsers, services, DTOs, value objects, and view models.

Keep parsing and external lookups out of Blade. Views should receive DTOs or view models with display-ready data.

## Access and data boundaries

- User-facing extractor routes require authentication and verified email addresses.
- Feature flags provide a master availability boundary.
- Gates and user entitlement methods provide the authorization boundary.
- Navigation visibility must agree with route authorization, but hidden navigation is never a substitute for authorization.
- Cached extraction results and exports must remain scoped to the current user or session.
- Uploaded operational documents are sensitive. Validate type and size, store them only as long as needed, and delete temporary files on both success and failure.
- Never expose secrets, raw storage paths, or another user's extraction identifiers.

## Brand system

### Color palette

| Token | Hex | Intended use |
| --- | --- | --- |
| Aviation Blue | `#1B365D` | Primary headings, backgrounds, controls, and aviation data |
| Compass Gold | `#C5A059` | Calls to action, highlights, focus accents, and icons |
| Cloud White | `#F8F9FA` | Open background space and text on dark surfaces |
| Midnight | `#0B0E14` | High-contrast text, deep surfaces, borders, and footers |
| Steel Gray | `#4A5568` | Secondary copy, labels, and subtle dividers |

The reusable `cc-*` classes in `resources/css/app.css` are preferred where they fit. Preserve equivalent dark-mode treatment whenever adding a light-mode style.

### Typography

- Use a clean sans-serif for interface and explanatory copy. The application currently loads Figtree.
- Use monospace for operational values that resemble a flight board: airports, flight numbers, routes, aircraft identifiers, and times.
- Create hierarchy through typeface, size, weight, and color.
- Avoid long blocks of uppercase text, artificial character expansion or compression, excessive tracking, and competing emphasis.

### Visual character

The interface should feel operational, calm, and trustworthy rather than decorative. Use generous whitespace, clear grouping, restrained borders, strong contrast, and responsive layouts that remain usable on small screens. Gold should guide attention, not cover large portions of the interface.

### Voice and copy

- Be concise, direct, and specific.
- Use crew-familiar language without unexplained software jargon.
- State what happened and what the user can do next.
- Keep punctuation restrained in headings and labels.
- Never imply that extracted information replaces required operational verification.

## Technical baseline

- Laravel 13 on PHP 8.4 in the Sail development image
- Livewire 4 for the interactive workflows
- Filament 5 for administration
- Laravel Cashier 16 for Stripe billing work
- Tailwind CSS 4, Alpine.js 3, and Vite 8 for the frontend
- MySQL 8.4 and Redis in the default Sail stack, with a separate in-memory Redis service for bid credentials
- PHPUnit 12, Pint, and Larastan for verification

Do not change dependencies or introduce new architectural layers without an explicit requirement.

## Working conventions

- Run project commands through `vendor/bin/sail`.
- Follow existing neighboring code before introducing a new pattern.
- Use named routes and existing gates, DTOs, view models, components, and services.
- Add or update a focused PHPUnit test for every behavior change.
- Run the narrowest relevant test while implementing.
- Run Pint after changing PHP files.
- Run Larastan once at the final integration checkpoint.
- Preserve unrelated working-tree changes.
- Record completed outcomes and a proposed commit message in `TODO.md`.

Refer to `README.md` for setup and deployment, `AGENTS.md` for mandatory contributor instructions, and `TODO.md` for current work.

## Context maintenance

Update this file when stable product language, architecture boundaries, workflows, or brand decisions change. Do not add temporary plans, credentials, environment-specific URLs, release notes, or speculative features here.
