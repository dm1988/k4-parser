# TODO Useage
- Sections:
  - TODO Useage
  - Roadmap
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
## Current focus: Pay audit checkpoint 3 — rule-backed credits, guarantees and premiums

**Goal.** Deliver checkpoint 3 of [FEATURE_PAY_AUDIT.md](pilot-flight-lifecycle/FEATURE_PAY_AUDIT.md#delivery-checkpoints): credits, guarantees and premiums from versioned, source-linked rules ([PAY_AUDIT_RULES.md](pilot-flight-lifecycle/PAY_AUDIT_RULES.md)), with unsupported rules and missing inputs left visible.

**Current implementation (2026-12-05).**
- **Rules.** `PayRuleCatalog` (`cba-2021-rules-10`) cites the 2021 CBA by section and printed/PDF page, with the source PDF's SHA-256. Each rule has a status, formula, attribution and needed evidence. A **Pay rules used** panel lists them on the page. Enabled: §5.E flight credit, §5.H.1 air deadhead, §5.G reserve, §5.I/§8 vacation and Personal Days, §5.N.2 training (conditional), §5.J/§7.C sick leave (conditional), §5.N.4 Computer Based Training (conditional), §5.C MBPG, §5.D.1 Monthly Pay and §5.F/§17.E Bid Line Guarantee (conditional), §5.L.1 Open Time on a day off, §5.L.2 non-flight duty on a day off (conditional) and §5.D.6 one-in-seven. Everything else is listed as not enabled.
- **Credits (committed: `feat: calculate flight and air deadhead credits from sourced pay rules`).** BLKCR is actual block on the departure UTC Day, conditional on the day not being a day off. DHD is 50% of scheduled block on a passenger carrier or 50% of actual block otherwise. The pilot confirms the carrier per deadhead leg revision, and a changed leg asks again. Values are exact seconds, stored as fractions when needed (`10801/2`). REG is composed from BLKCR, DHD and RSRV once. Reserve days, ground transfers and unlogged legs stay incomplete.
- **Day statements.** In **Day statements**, the pilot picks a past UTC Day and a question from one list, then states whether the Day was a Scheduled Duty Free Day Off, which reserve they performed (R-1 to R-4, or none), whether they were in Training, whether it was vacation or a Personal Day, whether they were on sick leave, which Computer Based Training they completed, when they reported and were released for non-flight Duty on a day off (UTC), and whether the company assigned it as an unpaid one-in-seven, with a source and an optional note. Statements are stored per Day (`subject_date`), supersede the active one and reject a stale form. A blank bid-line or roster day is never treated as a day off, because trades and line changes move days off.
- **Premiums (commit: `feat: calculate day-off flying and one-in-seven premiums from day statements`).** Flying on a stated day off is Open Time (§5.L.1.a): OTBLK carries the actual block once, with a 1.5 pay weight, in addition to Monthly Pay (§5.D.2, §5.L.1.b), and never as BLKCR or toward the guarantee. DOFF composes OTBLK and OTRSRV. A stated work day removes BLKCR's day-off condition. A stated day off with nothing logged is evidence of zero credit, so pilots can complete a Month. Each recorded one-in-seven beyond three in a contract Month earns 4 PCH (§5.D.6) and counts toward the guarantee (CRTMBG = REG + 1N7). TLDOFF shows the Month's day-off hours. Credit components now carry `pay_weight` and `toward_guarantee` for checkpoint 4.
- **Reserve (commit: `feat: credit performed reserve from day statements`).** A Day the pilot stated as performed R-1, R-2 or R-3 is credited the greater of 4 PCH or the Day's actual PCH (§5.G). RSRV is the top-up above that Day's BLKCR and DHD, so REG reaches the greater of the two and the minimum is never added on top. It counts toward the guarantee through REG. When the Day's flight or deadhead credit is incomplete, RSRV waits for it. R-4 is a known zero: it earns no reserve pay credit (§25.D.6, printed 188 / PDF 200). Reserve in the saved schedule asks for a statement instead of being credited, and "No reserve performed" makes it a known zero. Reserve on a stated day off is OTRSRV under §5.L.2 (see Duty on a day off). Without a day-off statement, RSRV carries the condition that the day was not a day off.
- **Vacation (commit: `feat: credit vacation and Personal Days from day statements`).** A Day the pilot stated was vacation earns 4 PCH (§5.I, §8.B: four hours of Flight Pay), and so does a Personal Day (§8.L.3). They show in VAC, this app's own column, because the Rainmaker vacation code is not verified. VAC counts toward the guarantee: CRTMBG is now REG + 1N7 + VAC. No duty is required on vacation (§8.C.1), so a vacation Day that also has flying, deadhead or stated reserve is not credited until the pilot resolves which is right. A vacation Day on a stated day off is not deducted from the bank (§8.C.2). Whether it is paid is not settled, so it is not calculated. Without a day-off statement, VAC carries that condition. "Neither" makes VAC a known zero.
- **Training (commit: `feat: credit training days from day statements`).** A Day the pilot stated they were in Training earns 4 PCH (§5.N.2) in TRNG, this app's own column, and counts toward the guarantee: CRTMBG is now REG + 1N7 + TRNG + VAC. §5.N.2 applies when fewer than 16 Days of Training are scheduled in the Bid Month. The audit counts the Days the pilot recorded per contract Month, which may be fewer than were scheduled, so each value assumes fewer than 16 were scheduled. At 16 or more recorded, §5.N.3 gives Monthly Guarantee instead, and those Days are not calculated because which guarantee applies is not settled. Training on a stated day off is paid once in OTDUTY under §5.L.2, and TRNG is a known zero there. A Training Day that also has flying, deadhead, reserve or vacation is not credited until the pilot resolves it. Computer Based Training (§5.N.4) is now its own rule, not enabled. The guarantee takes its credit totals as a keyed list, so later credits do not change its signature.
- **Sick leave (commit: `feat: apply sick leave to contract-Month guarantees`).** Sick leave earns no daily credit; a stated sick Day is evidence, so its credits are known zeros. §7.C.3 pays sick leave to bring Monthly Pay up to MBPG at the end of the Bid Period, never above it, debiting the bank one Day for each Day needed. So in a contract Month with recorded sick Days, MBPG carries the condition that the bank covered the Days needed. A Hard or Composite Line holder who used sick leave on the line's first Duty Day loses the Bid Line Guarantee, and the first Duty Day is not recorded. So AWDBPG needs evidence in such a Month, and the guarantee falls back to "at least MBPG". A Reserve Line is unaffected. Sick Days on a stated day off (§7.C.5) or on a vacation Day (§7.G) are not counted.
- **Computer Based Training (commit: `feat: credit computer based training from day statements`).** The CBT column uses the code from Rainmaker's guide. Completing all CQ CBT examinations earns 4 PCH "above MBPG" (§5.N.4.a). That is read as paid in addition to Monthly Pay, as for Open Time on a day off, so it never counts toward the guarantee, and the reading is a condition. A special or FAA-required course with a test earns 1 PCH (§5.N.4.b) and counts toward the guarantee. CRTMBG takes only the CBT credit marked toward the guarantee, through `towardGuarantee()`. One completion per Day is recorded. CBT on a stated day off carries a condition that §5.N.5 may also apply. With this, every first-release non-flight category has a rule; the "not calculated" coverage line for them is removed.
- **Duty on a day off (commit: `feat: pay non-flight duty on a day off from report and release`).** §5.L.2 pays non-flight Duty on a Scheduled Duty Free Day Off (reserve, deadhead, training or another assignment) the greatest of 4 PCH, the assignment's PCH or the actual hours of Duty, above Monthly Guarantee. A new **Duty on a day off** statement records report and release in UTC, stored in `duty_started_at` and `duty_ended_at`. Duty runs from report to release (§18.B). The release must touch the Day, have ended and be no more than 48 hours after report. "Did not report" needs no times. One amount per Day, never counted toward the guarantee: OTRSRV when reserve is the only assignment, otherwise OTDUTY, this app's own column under DOFF. Performed R-1 to R-3 with no further assignment pays 4 PCH, the supported minimum, because the clause does not require pay for every hour of a reserve assignment. Reported standby above 4 hours is named in a condition but not credited; for R-1 the condition notes that its Duty Time starts at report (§25.A), the strongest case for more. A deadhead or Training the same Day is a further assignment, so its Duty hours count. Training is paid once: §5.N.5's 4 PCH is read as the assignment's PCH (Codex contract review, provisional and shown as a condition). A known deadhead credit counts as the assignment's PCH. An unconfirmed carrier becomes a condition that the deadhead's own credit is no more than the Duty hours. Day-off deadhead is a known zero in DHD. Duty past 0000Z is counted on the recorded Day, with a condition. Deadhead with no record, "did not report" with deadhead, planned reserve with no statement, duty on a Day not stated as a day off, and duty periods that overlap another Day's ask for evidence. Flying the same Day (§5.L.1) and R-4 on a day off are not calculated.
- **Guarantees.** Compared per contract Month (§2 Month, Bid Period of §17.B), not per payroll month. A payroll month that touches two Months shows two Line Guarantee values, never summed. `PayAwardEvidence` reads the pilot's own award from K4 Bids (profile fleet, saved employee number, latest published award report) and the awarded line's published value. `PayGuaranteeBuilder` shows MBPG (64 PCH), AWDBPG (not applicable on a Reserve Line), the floor (the greater of the two), CRTMBG (the Month's REG), MBGBAL (top-up, never below zero), TLDON (greater of floor and credits) and ADLMBG. TLDON and MBGBAL are known only when every day of the Month has a known REG; otherwise TLDON keeps a lower bound. DYMBG is the floor divided by the Month's days, exact, as an explanation only. Without an award the guarantee is "at least MBPG" with the reason (no K4 Bids access, no fleet, no employee number, no published award, not in the award, no published line value).
- **Display.** The header shows Credit Hours Due and one Line Guarantee per Month. The Bid and Credit summaries have one column per Month and list each Month's awarded line or why it is missing. `†` marks a known value with a condition and `n/a` a value that does not apply. The daily table hides DOFF (with OTBLK, OTRSRV and OTDUTY), 1N7, TRNG, CBT and VAC when every day is 0 or blank, and says which are hidden; a day that needs evidence or is not calculated keeps its column. The legend still lists every column.
- **Saved runs.** Payload schema 3 stores components, rules, bid Months, `credit_version` and `guarantee_version`. Reopening names a changed carrier confirmation, reserve assignment, bid award or line, and a rules version change.

**Problem addressed.** Pilots can compare generated credits and the Monthly Pay floor with Rainmaker, with each value traced to a cited rule and each gap named.

**Validation (Codex readings for duty on a day off).** `sail bin phpunit --filter=PayAudit`: 62 passed, 488 assertions. Pint and Larastan clean on the changed paths. `PayAuditDayOffDutyTest` adds R-1 standby held to 4 PCH, Training with 6 hours of Duty paid once at 6 PCH, and "did not report" on a Training day off; `PayAuditTrainingTest` covers Training on a day off with no record.

**Validation (duty on a day off).** `sail bin phpunit --filter=PayAudit`: 59 passed, 464 assertions. Pint and Larastan clean on the changed paths; the migration rolls back and re-runs. `PayAuditDayOffDutyTest` covers reported Duty on reserve, "did not report" on reserve, deadhead past 0000Z with an unconfirmed carrier, duty with no other assignment, every needs-evidence and unsupported case, validation, the stale form and the Livewire error mapping. The premium, reserve and training tests were updated for the new day-off values.

**Validation (CBT).** `sail bin phpunit --filter=PayAudit`: 56 passed, 423 assertions. Pint and Larastan clean on the changed paths. `PayAuditCbtTest` covers both CBT kinds, "No", another pilot's statement, the Month total with only the tested course in CRTMBG, validation and the stale form.

**Validation (sick leave).** `sail bin phpunit --filter=PayAudit`: 54 passed, 410 assertions. Pint and Larastan clean on the changed paths. `PayAuditSickLeaveTest` covers a sick Day with no daily credit, the MBPG condition, sick Days on a day off or vacation not counted, a Hard Line's guarantee left open and restored by "No", another pilot's statement, validation and the stale form.

**Validation (training).** `sail bin phpunit --filter=PayAudit`: 51 passed, 398 assertions. Pint and Larastan clean on the changed paths. `PayAuditTrainingTest` covers the daily credit and its conditions, "No", another pilot's statement, a 15-Day Month toward CRTMBG, the switch at 16, training on a stated day off, flying or vacation on the same Day, validation and the stale form. In one full run, `PayAuditAdministrationTest` failed its Filament notification assertion once. It passed alone and on the rerun; this change does not touch it.

**Validation (vacation).** `sail bin phpunit --filter=PayAudit`: 47 passed, 376 assertions. Pint and Larastan clean on the changed paths. `PayAuditVacationTest` covers vacation and Personal Days, "Neither", another pilot's statement, the day-off condition and its removal, a whole Month toward CRTMBG, vacation on a day with flying or reserve, vacation on a stated day off, validation, the stale form and freshness.

**Validation (reserve).** `sail bin phpunit --filter=PayAudit`: 43 passed, 352 assertions. Pint and Larastan clean on the changed paths. `PayAuditReserveTest` covers the R-1 to R-3 top-up with no flying, partial flying and flying above 4 PCH; R-4; another pilot's statement; the day-off condition and its removal; planned reserve without a statement; "No reserve performed"; an incomplete Day; reserve on a stated day off; validation; the stale form and freshness. The planned-reserve assertions in `PayAuditCreditTest` moved from not calculated to needs evidence.

**Validation (premiums).** `sail bin phpunit --filter=PayAudit`: 40 passed, 326 assertions. Pint and Larastan clean on the changed paths; the migration rolls back and re-runs. `PayAuditPremiumTest` covers Open Time on a stated day off, the work-day statement, another pilot's statements, non-flight duty on a day off, the one-in-seven count and supersession, validation, the stale form and freshness.

**Validation (guarantees).** All 35 pay audit tests pass, including `PayAuditGuaranteeTest` (6 tests, one opening a run saved in the schema 2 shape) and `PayAuditCreditTest` (6). A wider run of the pay audit, profile, fleet and crew bid suites passed 470 of 474. The only failure, `CrewBidsTest::test_access_policy_hides_navigation_and_protects_routes` (dashboard link count), also fails on the previous commit. Pint and Larastan pass on the changed paths. Writing the guarantee tests caught an MBPG caveat stored as the reason instead of the condition, and a Month credit lower bound dropped when some days had no evidence. Larastan showed that schema 2 tables lack the new Month keys, so the `Table` type marks them optional and the old single Line Guarantee keeps its label. All of these are fixed.

**Limitations.** Surface deadhead (§5.H.2), flying or R-4 combined with non-flight duty on a day off (§5.L.1 with §5.L.2), hostile area, late travel home, transition and carry protections are not calculated. The OTPREM, TDOTPREM and TL200OT mappings and CDHRS are not verified. Guarantee proration for unavailability (§5.C.1), Composite and CQ Training Lines, ADJBPG removals and credits not recorded here are not applied. The sick leave bank, its debits and the §7.C.3 administrative charge are not tracked. The vacation bank, pay in lieu of vacation (§8.K) and the §8.B condition that the pilot was available for their other scheduled Duty Days are not tracked; ABVMBG, ABVGUAR and CDHRS are unsupported. A day with no confirmed entry, schedule leg, reserve or day-off statement counts as unknown, so a Month is complete only when every day off is stated. The Lines PDF marks each day off on a line as `OFF` (UTC), which could state most days off from the awarded line. The contract review supports an awarded `OFF` as the initial day-off baseline. It is not implemented, because which package revision underlies an award is still unknown (`CREW_BIDS.md` S9). Not reviewed in a real browser.

Commit message: `feat: compare contract-Month guarantees from the bid award`

## Completed: Pay audit checkpoint 2 — Rainmaker-style daily table and summary groups

**Goal.** Deliver checkpoint 2 of [FEATURE_PAY_AUDIT.md](pilot-flight-lifecycle/FEATURE_PAY_AUDIT.md#delivery-checkpoints) using the layout and data contract in [PAY_AUDIT_RAINMAKER.md](pilot-flight-lifecycle/PAY_AUDIT_RAINMAKER.md), for manual comparison with Rainmaker.

**Current implementation (2026-12-04).**
- **Daily table.** One row for every date in the selection, in UTC. Each row has Day, Src (Logbook, Schedule or Mixed), Details and EQP, then the registry columns. **Sched block** and **Actual block** are this app's own basis columns and are never payable credit. Then come REG (BLKCR, DHD, RSRV), DOFF (OTBLK, OTRSRV), 1N7, PDDOM, PDINTL and DYMBG. REG and DOFF expand to their children with a keyboard button. Totals sit at the top, showing decimal hours above H:MM, and repeat at the bottom for periods longer than 14 days. An H:MM/Decimal toggle, **Print** and **Print with all details** are available, and the print view is landscape with the navigation hidden.
- **Cells.** Every cell has a state: known (zero allowed), unknown, needs_evidence or unsupported. Unknown and unsupported cells are blank on screen with a screen-reader reason; they are never zero. When inputs are missing, a total is labelled **Known subtotal** with the number of missing inputs and unknown days. The Actual block known subtotal matches the checkpoint 1 subtotal.
- **Day details.** Expanding a day shows each activity with Details, Flt / Seq / Eqp, DHD / POS, ORG / DST, STD / STA, ATD / ATA, SkdDur / ActDur and Generated credit, plus review reasons and logbook links.
- **Schedule evidence.** `ScheduleEvidenceAdapter` reads the pilot's own active schedule legs for STD/STA and scheduled block. A scheduled operating flight with no confirmed logbook entry counts as a missing actual input; it is never treated as flown.
- **Header and summaries.** The header shows pilot, context, payroll months, Actual block, and Credit Hours Due / Line Guarantee / Gross pay as not calculated. Position comes from the profile seat (First Officer/Captain) and fleet from the profile fleet. Both are frozen in each saved run, and a later profile change is named on reopening. Kalitta pilots are home based, so domicile is not shown. Line type shows as not recorded. The Bid, Credit, Day OFF / Premium and Other summary groups list every code as not calculated. The Bid Period Pay group is reference only. A legend lists each column's meaning, unit, Live/Guide/App evidence and status, plus the documented codes not shown.
- **Saved runs.** The table is stored in the run payload (schema 2) and is never recomputed. Freshness also names changed schedule legs. A run saved before the table existed still opens, with a notice.
- **Review list.** On the live page, only flights that need action are open. Earlier confirmations are collapsed under **Your confirmations**.
- **Fleets.** A new `fleets` table (code such as `777`, name, active, notes) with a Filament **Fleets** resource for admins. Admins add unassigned aircraft to a fleet and remove them from its Aircraft tab; the Aircraft form and table also show the fleet. A fleet with aircraft or pilots cannot be deleted; deactivate it instead. Pilots choose their fleet in Profile from the active fleets and keep one that was later deactivated. `FleetSeeder` (run from `DatabaseSeeder`) creates 747 and 777 and links aircraft whose model starts with the code. The fleet is one current value with no dated history; Kalitta fleets currently have no pay difference (owner decision, 2026-12-05).

**Problem addressed.** Pilots can now compare the generated table with Rainmaker day by day without reading a list. Nothing reads Rainmaker or calculates differences against it.

**Validation.** `PayAuditTableTest` (6 tests) passes, plus `PayAuditTest`, `PayAuditAdministrationTest`, the seeder test, navigation, reports, route authorization and schedule workflow suites (70 tests). For fleets, `FleetResourceTest` (4 tests) and the profile fleet test pass with `ProfileTest`, `PayAuditTableTest`, `PayAuditTest`, `AircraftResourceTest`, admin authorization and navigation, model conventions and the payroll seeder test (86 tests). Larastan caught the seeder's numeric fleet codes turning into integer array keys; the list now keeps them as strings. Pint and Larastan pass on the changed paths. Larastan found a dead fallback for legs without a departure time; the column is NOT NULL, so it was removed. Checked the rendered page in headless Chrome at desktop and 390 px widths with local data. That caught the review list pushing the table off-screen and a misleading `0:00` total when nothing was known; both are fixed.

**Limitations.** Every credit, guarantee, premium and per diem cell is unsupported until checkpoints 3–4. Local time, CSV/JSON export, a selected-day mobile detail view and print continuation labels are not built. Print and keyboard behavior were not reviewed in a real browser session, and dark/light review belongs to checkpoint 5. Cell values are integer seconds; rational values arrive with percentage rules in checkpoint 3.

Commit message: `feat: add the Rainmaker-style daily pay audit table`

## Completed: Pay audit checkpoint 1 — confirmed-logbook adapter, date selection, payroll calendars and saved runs

**Goal.** Deliver checkpoint 1 of [FEATURE_PAY_AUDIT.md](pilot-flight-lifecycle/FEATURE_PAY_AUDIT.md#delivery-checkpoints): the confirmed-logbook adapter, payroll-month and exact-date selection, admin period and calendar definitions in Filament, and a stored run.

**Current implementation (2026-12-04).**
- **Pilot audit.** **Reports → Pay audit** (`/audits/pay`, `App\Livewire\PayAudit`) is gated by `features.pay_audit` (admins only until `FEATURES_PAY_AUDIT_FOR_ALL_USERS`) and the logbook cohort. A pilot selects a published payroll month or exact inclusive UTC dates (366 days at most) and an actuals cutoff that cannot be in the future. Exact dates that cover part of a month are labelled partial.
- **Adapter.** `ConfirmedFlightAdapter` reads only the pilot's current confirmed revisions; drafts, amendment drafts and other pilots' entries are never used. A flight counts when it is linked to the pilot's own schedule leg or the pilot confirms it with a source. Otherwise it waits in **Needs review**. Simulator, positioning and ground entries are listed under their own rules. Block is UTC OUT–IN. A logbook total that differs is noted, not used. A reported total counts only when the pilot confirms it for that exact revision. Flights on the same schedule trip outside the dates are shown as context. A trip that crosses a payroll month is flagged, because §5.M transition pay is not calculated.
- **Missing inputs.** The subtotal is completed actual flight block only. Scheduled block, guarantees, deadhead, non-flight duty, premiums, per diem, banks and gross pay are each listed as not calculated, never as zero.
- **Administration.** Filament **Pay audit → Payroll calendars** holds one calendar per context and year. Payroll months are drafts until published. Each publication is a numbered, immutable revision, and a correction needs a reason. Overlapping months are rejected. Calendar PDFs are checked for PDF content, stored privately, de-duplicated by SHA-256 and published separately; replacing a published PDF needs a reason. Pilots open only the latest published PDF.
- **Saved runs.** **Save this audit** stores an encrypted, fingerprinted run with the period revisions, logbook revisions, PDF and confirmations it used. Saving again returns the same run. Reopening a run never recomputes it; it names newer amendments, corrected months, PDFs or confirmations and links to a fresh audit. Pilot confirmations are superseded, never edited, and a form opened before another change is rejected. Account deletion removes runs and confirmations.

**Problem addressed.** The pay audit needs a reproducible, owner-scoped base before Rainmaker-style tables and contract rules can be added. Nothing reads Rainmaker, imports PDFs or clipboard data, or writes to the logbook, schedule or bid packages.

**Validation.** `PayAuditTest` and `PayAuditAdministrationTest` (17 tests) pass with synthetic data, plus the navigation, flight-time report, delay history, route authorization, policy and model-convention suites (60 tests). Pint and Larastan pass on the changed paths. The tests found and fixed a Filament coverage column that failed on months without a neighbor, and stale review errors after a successful confirmation.

**Limitations.** Concurrency was tested on SQLite only; the spec also asks for MySQL. The production migration is not run. Checkpoints 2–5 are not started: Rainmaker-style daily table and summary groups, rule-backed credits/guarantees/premiums, per diem/banks/gross and exports, and the cohort release review (desktop/mobile, keyboard, light/dark, print).

Commit message: `feat: add the pay audit base from confirmed logbook revisions`

**2026 payroll months (2026-12-04).** The owner confirmed that the 2026 Payroll Calendar PDF sets the payroll-month bounds: a month is every work window whose last work day falls in it. `PayrollCalendar2026Seeder` transcribes the 27 printed windows and check dates (source SHA-256 `17618196…6a3`) and publishes 2026-01 to 2026-12. The months run gap-free from January 1 to December 30. July (June 18–July 29) and December (November 19–December 30) have three windows; the others have two. Running it again changes nothing. If a month's published bounds differ from the PDF, it publishes a new revision instead of editing the old one. It is not called from `DatabaseSeeder`; run it with `db:seed --class=PayrollCalendar2026Seeder`. Seeded locally. The PDF itself still needs uploading and publishing in Filament. Updated the spec and the admin PDF description, which had said the calendar does not set month bounds. `PayrollCalendar2026SeederTest` passes.

Commit message: `feat: seed the 2026 payroll months from the payroll calendar`

## Completed: Specify the logbook-driven pay audit

**Goal.** Give Codex the data and layout contract for generating pay tables a pilot can compare manually with Rainmaker.

**Current implementation.** Documentation only, based on `pilot-flight-lifecycle` at `c3c9feafbf71364560407de689537eca17156138`. [FEATURE_PAY_AUDIT.md](pilot-flight-lifecycle/FEATURE_PAY_AUDIT.md) defines confirmed-logbook inputs, supporting non-flight evidence, ownership, saved runs and delivery slices. [PAY_AUDIT_RAINMAKER.md](pilot-flight-lifecycle/PAY_AUDIT_RAINMAKER.md) records the observed page hierarchy, daily/activity fields, summary codes, units, incomplete states and generated view-model contract. [PAY_AUDIT_RULES.md](pilot-flight-lifecycle/PAY_AUDIT_RULES.md) defines rule provenance, exact arithmetic, guarantee/premium treatment, synthetic examples and implementation acceptance cases. Linked the specification from Phase 3 in the existing delivery plan.

**Problem addressed.** The scheduled bid estimator does not establish actual monthly pay, and the logbook cannot establish every non-flight entitlement. The owner selected manual visual comparison after rejecting clipboard import. V1 includes credits, guarantees, premiums, per diem, banks and gross pay; biweekly settlement and take-home estimates remain deferred. No Rainmaker import, credentials, automated differences or payroll actions are included.

**Validation.** Checked documentation links, JSON examples, synthetic arithmetic, whitespace and the documentation-only change set. No PHP, JavaScript, schema or dependency changes; application tests, Pint and Larastan were not required. The feature and its proposed acceptance checks remain unimplemented.

Commit message: `docs: specify logbook-driven pay audit tables`

**Period/calendar follow-up (2026-12-04).** Added the owner's date-selection decisions: pilots can select a payroll month or exact inclusive dates; admins manage versioned official period boundaries and the pilot-accessible annual payroll calendar PDF. Reviewed the local Logbook and Flight time report read-only and reused their UTC From/Through control pattern in the specification. Reviewed the supplied one-page 2026 Payroll Calendar visually and as text; recorded representative grouped work windows/check dates, the explicit November 25 check date, year crossings and the following-month last-check per-diem note. Kept the PDF separate from monthly compensation-period definitions, and kept custom-range subtotals separate from full-period guarantees. The source PDF and private logbook records were not committed. Biweekly settlement/net calculations remain deferred.

Validation: checked the source-derived date examples against the PDF, date arithmetic, documentation links, whitespace in changed sections and the Markdown-only diff. No application behavior was changed or tested.

Follow-up commit message: `docs: define payroll month and custom date selection`

**Filament clarification (2026-12-04).** Payroll calendar and official compensation-period administration belong in the existing Filament panel, using its resource/form/table/action conventions and admin policies. Pilots retain month/custom-date selection and published-PDF access in the audit workspace without needing panel access. Updated the specifications and authorization acceptance case; documentation only.

Commit message: `docs: place payroll calendar management in Filament`

## Completed: Investigate Jeppesen Crew Access from Linux

**Outcome (2026-12-04).** Microsoft publishes Global Secure Access (GSA) clients for Windows, macOS, Android, and iOS. A Linux host or Sail container has no supported native client for the GSA connection described. Microsoft Defender for Endpoint can run on supported Linux servers, but device-risk and compliance checks still depend on K4's Intune and Entra policies. The reported Defender requirement has not been verified against those policies. [GSA client platforms](https://learn.microsoft.com/en-us/entra/global-secure-access/concept-clients) · [Defender on Linux](https://learn.microsoft.com/en-us/defender-endpoint/mde-linux-prerequisites) · [Defender and Conditional Access](https://learn.microsoft.com/en-us/defender-endpoint/conditional-access)

| Option | What it means for Crew Access |
| --- | --- |
| **GSA Private Access** | Requires a supported endpoint running the GSA client. Use the existing managed device for the first trial. If K4 offers a managed remote desktop, Microsoft supports single-session Azure Virtual Desktop and Windows 365 for the Windows client. Sign in and open Crew Access inside that desktop session. [GSA limitations](https://learn.microsoft.com/en-us/entra/global-secure-access/reference-current-known-limitations) · [Windows client prerequisites](https://learn.microsoft.com/en-us/entra/global-secure-access/how-to-install-windows-client) |
| **GSA Internet Access via Explicit Forward Proxy** | K4 IT could pilot Microsoft's preview browser proxy on an approved Linux desktop. It can redirect the user to Microsoft Entra sign-in and applies to Internet Access traffic only. The browser must use the tenant's proxy configuration, and K4 must confirm that its device and access policies permit the setup. This is an interactive browser option. [Proxy overview](https://learn.microsoft.com/en-us/entra/global-secure-access/concept-explicit-forward-proxy) · [Proxy configuration](https://learn.microsoft.com/en-us/entra/global-secure-access/how-to-configure-explicit-forward-proxy) · [Proxy limitations](https://learn.microsoft.com/en-us/entra/global-secure-access/reference-current-known-limitations#explicit-forward-proxy-preview-limitations) |
| **GSA remote network** | Tenant-managed IPsec can route Internet Access and Microsoft traffic from an approved network. Private Access and user-aware GSA security profiles require the client. The IPsec tunnel provides network routing without an interactive user login. [Remote network connectivity](https://learn.microsoft.com/en-us/entra/global-secure-access/concept-remote-network-connectivity) |

**Microsoft sign-in from K4 Parser.** A Linux-hosted web app can open Microsoft's hosted sign-in page using an Entra app registration. That login authenticates the user to K4 Parser and can request tokens for APIs that explicitly authorize the app. Clicking a sign-in button in K4 Parser does not enroll the host, establish a GSA connection, or give Laravel the user's signed-in Jeppesen browser session. A future “Open Crew Access” link can use the user's own managed browser and let GSA or Jeppesen request sign-in there. [Microsoft identity platform app types](https://learn.microsoft.com/en-us/entra/identity-platform/v2-app-types) · [OAuth authorization code flow](https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-auth-code-flow)

**K4-specific evidence still needed.** The unauthenticated research browser could not open the supplied Crew Access page. The working device's GSA diagnostics or K4 IT's GSA traffic logs can identify the forwarding profile for `cks.jioc-prod.aws.atjepp.com`. Entra sign-in logs can identify which application or resource triggered the prompt and which Conditional Access controls applied. The URL alone leaves the profile, the purpose of the prompt, and the enforced device requirements unverified. [GSA advanced diagnostics](https://learn.microsoft.com/en-us/entra/global-secure-access/troubleshoot-global-secure-access-client-advanced-diagnostics) · [GSA traffic logs](https://learn.microsoft.com/en-us/entra/global-secure-access/how-to-view-traffic-logs) · [Entra sign-in diagnostics](https://learn.microsoft.com/en-us/entra/identity/conditional-access/troubleshoot-conditional-access)

**Schedule import direction.** Prefer a K4-approved schedule export, feed, or documented read-only API for the signed-in pilot's own roster. Availability of an export, feed, or API for this tenant is unverified. If no structured option is available, use an approved schedule printout, screenshots, or copied roster text from the managed browser. K4 Parser already accepts PDFs, images, and text through its roster extractor, and parsed results can be reviewed before importing them into Pilot Schedule. A Jeppesen sample is needed to verify that the parser recognizes its layout and time basis. Keep Microsoft credentials and portal sessions on the approved endpoint and send only the roster data needed for import.

**Commit message** `docs: assess Jeppesen Crew Access integration on Linux`

## Completed: K4 Parser Laravel Sail migration to Colima

Outcome (2026-11-24). All four K4 Parser services run on Colima with the migrated PHP 8.4 image. Laravel uses the existing SQLite database. The Colima override removes the web build, sets the local app URL and uses the Compose hostname for Redis. Plain Sail uses the project override from the local `.env`, and the web container runs as the host UID and GID `501:20`. The K4-only start and status commands were exercised.

The source MySQL and Redis volumes and live SQLite database were backed up and checksum-verified. The Desktop archives were restored into new, detached Colima volumes and compared with the backup files. A temporary MySQL clone booted and had zero non-system tables. The Redis snapshot was valid with zero keys. The four original K4 Parser Desktop containers are still stopped, and the Personal Finance pilot continued running.

Both local Laravel endpoints returned HTTP 200. Read-only Artisan checks, MySQL and Redis connectivity, SSHFS permission checks, Composer, the Vite CLI and 16 focused tests with 54 assertions passed. Larastan ran once and reported zero errors. VS Code is configured for new terminals to use Colima. A direct integrated terminal check was blocked by macOS Accessibility settings. The existing migration reports include the backup paths and rollback commands.

Commit message: `chore: migrate K4 Parser Sail development to Colima`

## Completed: Flight plan brief: Improve offline fuel calculator

- [x] Preserve entered data, accept fuel in thousands of pounds, and simplify the waypoint accordion.

Goal: Retain Off time, starting FOB, ATA, and AFOB when switching tabs/apps; accept exact pounds and thousands of pounds; show a larger destination fuel estimate in a third accordion column; remove the redundant Planned FOB (FRMG) detail line.

Current implementation: Drafts used tab-scoped session storage with reactive and page-hide saves. Fuel entries were interpreted as exact units, and expanded waypoints used two columns with the destination estimate remaining inline.

Problem: Chrome users reported losing inputs after switching tabs/apps. Short pound entries needed support, and the expanded waypoint view needed clearer emphasis on estimated destination fuel.

Outcome (2026-11-21): Drafts now use persistent browser storage scoped to owner, release, and source facts, migrate existing session drafts, save synchronously on input and before tab freeze, and clear both stores on reset. Unchanged tabs do not overwrite another tab's newer saved inputs during lifecycle saves. Confirmed with the user that 1–3 digits before the decimal mean thousands of pounds (`85` = 85,000 LB; `85.5` = 85,500 LB), while 4+ digits mean exact pounds (`85000` = 85,000 LB); kilogram entries retain exact-unit behavior. Both fuel inputs display their interpreted amount. Expanded waypoints now have three responsive columns with a larger destination estimate in the third; collapsed rows retain the current inline estimate. Removed the redundant Planned FOB (FRMG) detail line.

Validation: Elevated Sail was available. All 30 focused JavaScript tests and all 10 offline calculator feature tests passed (127 PHP assertions). The production Vite build, Pint, the single Larastan run (zero errors), and whitespace checks passed. Tests cover app-switch recovery with a new tab session, legacy draft migration and failures, reset, unchanged-tab overwrites, owner/source isolation, and mixed shorthand/exact fuel calculations. Chrome's actual tab-discard behavior and the responsive layout were not manually exercised in a browser. Preserved all unrelated working-tree content; no other task was implemented.

Commit message: `fix: preserve offline fuel inputs and improve waypoint estimates`

Layout review follow-up (2026-11-21): Balanced the expanded row's vertical padding and matched its responsive horizontal inset to the section header. Top-aligned the three columns with consistent spacing and line height; matched ATA/AFOB input widths and padding; moved TBO and ETA messages below their inputs so supporting text does not offset the controls. Added a subtle destination divider, right-aligned destination values on wider screens, and retained left alignment when stacked. Missing or invalid destination values now use smaller text, while calculated fuel retains its larger emphasis. The focused calculator rendering test passed (1 test, 52 assertions), as did the production Vite build, Pint, and whitespace checks. No new tests were added for styling; the task's passing Larastan result was retained without another run for this layout-only follow-up. Browser screenshot verification remains outstanding. Preserved unrelated changes and user staging.

Layout follow-up commit message: `style: align expanded waypoint calculator columns`

Screenshot review follow-up (2026-11-21): Reviewed `IMG_0533.jpg` and corrected the Inputs row's misalignment caused by the extra fuel-preview line inside a bottom-aligned label. Moved interpreted fuel into a right-hand suffix inside both starting FOB and waypoint AFOB fields, reserving input padding for it. Used a responsive input grid with matching 44px control heights, compact release reference values, one short visible pounds example, and a native Calculation details disclosure for longer notes. Preserved fuel calculations, saving, explicit units, warnings, and label associations. All three focused rendering/label tests passed (93 assertions); Vite build, Pint, and whitespace checks passed. No styling tests or dependencies were added, and the task's single passing Larastan result was retained. The supplied screenshot was reviewed; the revised screen was not captured in a browser.

Screenshot follow-up commit message: `style: simplify fuel inputs and align calculator controls`

## Completed: Simplify Pay Audit confirmations

Pilot confirmations require an answer and a source. Common sources and exclusion reasons are available as one-tap choices, and an explanatory note is optional. Editing a statement or an applicable carrier confirmation restores the saved answer and source. Each completed day in the daily table opens the statement form with its UTC date filled in.

The focused Pay Audit suites passed 32 tests with 205 assertions. After integrating day-duty edits, 18 focused tests passed with 131 assertions. Pint and the production asset build passed. Commit message `feat: simplify Pay Audit confirmations`.

## Completed: Simplify logbook entry

Confirmed amendments show the edited fields and accept an optional private note. Revision history, totals, and exports still follow the confirmed revision. **Use calculated times** fills blank durations from actual clock times, and **More details** holds the less-used logging fields.

Validation passed for 20 focused Logbook tests with 189 assertions. Pint and the targeted Larastan recheck passed. Commit message `feat: simplify logbook entry and amendments`.

## Completed: Reuse LogTen import settings

The import form prefills the pilot's last source logbook and time basis and keeps both editable. Reopening a prior preview makes its settings available for the next import in the same session.

Validation passed for seven focused import tests with 79 assertions. Commit message `feat: reuse settings for repeat LogTen imports`.

## Unified upload

The original Schedule upload sent pilots through the standalone extractor and its results page before showing the schedule change review. A cached result could make an import start on the previous roster, and the results page gave **Extract another roster** more visual emphasis than **Review and save to schedule**. Flight Plan Brief processed the first PDF automatically, but **Extract another flight plan** cleared the active brief before the replacement was chosen or parsed.

Schedule direct review (2026-12-06). **Import schedule** opens the file picker on Schedule. A single roster PDF opens the existing change review automatically after extraction. Screenshots stay selected across picks until the pilot chooses **Review N files**. The review names any files that failed and still requires **Save to schedule**. Removals require an explicit selection. The standalone extractor still opens its extraction results and calendar exports.

For the review layout, put affected dates and change counts beside the save action before the detailed lists. Keep ambiguous matches and failed uploads visible at that decision point.

Flight Plan Brief repeat upload (2026-12-06). **Upload new release** opens the file picker from the current brief. The page shows progress above the active brief, then opens the new overview after successfully processing and saving the replacement. Cancelling the picker or encountering an upload error keeps the existing brief and task open. The delay form saves pending edits before a replacement starts, and **Save to timeline** remains an explicit action.

Schedule validation. The focused suites passed 64 tests with 558 assertions, including the standalone extractor. All five new cases passed again after the final permission check change. Pint, the targeted Larastan recheck, the production asset build, and whitespace checks passed. Browser testing passed per the user's report.

Schedule commit message `feat: open roster uploads directly in schedule review`

Flight Plan Brief validation. Fifty focused PHP tests passed with 571 assertions, and all 15 focused JavaScript tests passed. Pint, Larastan, the production asset build, and whitespace checks passed. Browser verification of the replacement picker remains open.

Flight Plan Brief commit message `feat: upload a replacement release from the active brief`

A shared upload button can follow. Use PDF content to identify the document when possible, ask for the type when uncertain, and reuse the selected file. Keep the standalone extractor and brief pages available for their results.

## Current focus: Schedule: Max file (screenshot) upload to config
Have setting in .env file as opposed to hard coded.
Currently:
max:5 set in validation
message validation: 'files.max' => 'You may upload up to five images.',

Goal:
Make the schedule screenshot count configurable through `.env`, retaining five as the default and using the configured value in validation, its error message, and upload help text.

Outcome (2026-11-19): Implementation blocked by unavailable Sail. `vendor/bin/sail ps` failed with "Docker or Podman is not running" both normally and with elevated access. Started Docker Desktop, but its VM repeatedly failed DHCP with "no route to host" and Sail remained unavailable. Per AGENTS.md, no application/configuration/test files were changed and no tests, Pint, or Larastan were run. Existing TODO.md changes were preserved; this task remains incomplete. The upload help text also hardcodes five in `resources/views/components/extract/form.blade.php`; it must stay consistent with the configured validation limit when implementation resumes.

Commit message for implementation: `feat: configure schedule screenshot upload limit`

References:
.env.example
app/Validation/ExtractValidationRules.php

## Plan: PEST architechure tests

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

## Plan: Flight plan: Reserve fuel
### Goal

Show alternate-airport burn and calculated FMS reserve fuel as distinct values. Resolve the reserve additive from the aircraft fleet record, with explicit support for 747-400F, 777-F, and 777-300ERSF. Keep source fuel quantities separate from the derived calculation and label every unit.

### Current implementation

- `FlightFuelExtractor` already extracts `ALTN` into `alternate` and `RESERVE` into `final_reserve`. `FuelPlanData` preserves these as separate `FuelQuantity` values; `BuildFlightPlanData` and `BuildFlightPlanPageData` retain them through serialization and saved-result loading.
- `FuelPresenter::alternateReserve()` returns only `fuelPlan.alternate`. `FlightReleasePageViewModel::fmsFields()` labels that value `Alternate Airport Reserves`, so alternate burn is presented as reserve fuel without a calculation. Fuel Score already lists the source Alternate and Reserve separately.
- The `aircraft` table stores tail number, type, model, and weight limits, but has no reserve additive. `AircraftWeightLimitResolver` provides an existing pattern for resolving aircraft data by normalized tail number during extraction.
- `AircraftWeightSeeder` imports 74Y, 77V, and 77X aircraft as 747-400F, 777-300ERSF, and 777-F. The connected development database currently contains 22, 7, and 8 records respectively. The original task notes that the full fleet is implemented in production; production coverage was not independently verified. `AircraftSeeder` alone covers only the two 777 models.
- `AircraftFactory` chooses type and model independently and only generates 777 aircraft. It needs consistent, explicit fleet states for this calculation's tests.

### Problem

The FMS label conflates alternate burn with reserve fuel. There is no stored aircraft additive or confirmed calculation contract, and current fixtures cannot reliably distinguish the three fleet models. A guessed formula, missing additive treated as zero, or mixed pounds/kilograms could produce a misleading operational value.

### Calculation decisions needed before implementation

- Confirm the exact FMS reserve formula: which of alternate burn:
  - alternate + finalReserve
- Supply approved additive values and units for each model;
  - the two 777 variants share a value, while 747 differs
  - 777 = 8,000lbs additive
  - 747 = ?
- Define the no-alternate case: whether the confirmed formula permits calculation without alternate burn. A missing value is not an explicit zero.
- Confirm calculation/display rounding. Recommended storage is whole pounds per aircraft, conversion through `FuelQuantity` when the release uses kilograms, and rounding only for display; adjust storage precision if the supplied values require it.

### Implementation plan

1. Add a new reversible migration for a nullable `aircraft.reserve_fuel_additive_lb` column, subject to the confirmed units/precision. Use no zero default. Add the fillable attribute and integer cast to `Aircraft`; keep existing migrations unchanged. Expose an optional, non-negative integer field with an `lb` suffix in the existing Aircraft admin form and a clearly labeled table column.
2. Populate approved fleet values through an idempotent, narrowly scoped seeder, separate from the schema migration. Match the established model names, leave unsupported models unavailable, and avoid overwriting configured tail-specific values on reruns. Verify production fleet coverage and populate additives before expecting complete reserve calculations. Keep 747 fleet import work outside this task unless records are actually missing.
3. Add an aircraft reserve-additive resolver following the normalized-tail lookup pattern and a small calculation service that consumes typed source quantities plus the resolved additive. Resolve during `HandleFlightPlanExtraction`, pass the result into the builder, and keep database queries and arithmetic out of Blade and presenters. Convert all required inputs into one unit before applying the confirmed formula; preserve explicit zero and return unavailable when a required input or additive is missing or invalid.
4. Extend normalized fuel data with separate additive and calculated FMS reserve fields, retaining `alternate` and `finalReserve` as source values. Serialize the additive used and the calculated result with the saved release so later fleet edits do not silently change an existing brief. Update DTO array shapes, builders, and saved-result tests. Older payloads without the new fields should still load, with calculated reserve unavailable until re-upload.
5. Replace the ambiguous FMS field with distinct `Alternate airport burn` and `FMS reserve fuel` values. Keep source `RESERVE` labeled as `Release reserve` wherever needed to distinguish it from the derived value. Update the FMS section's source-only heading/evidence text to acknowledge the calculation, and distinguish missing release data from unavailable fleet configuration. Reuse the existing metric components and compact layout.
6. Add deterministic factory states for all three models with matching type/model values. Cover resolution, the approved formula, normalized tails, missing/unknown aircraft, unconfigured additives, explicit zero, invalid values, unit conversion, and the approved no-alternate behavior. Verify that calculated values survive save/reload and that older saved releases retain honest unavailable states.

### Validation for implementation

Run only affected PHPUnit tests through Sail: the new resolver/calculator tests, affected DTO/builders/serializer tests, `AircraftResourceTest`, additive-seeder tests, FMS view-model tests, and `tests/Feature/Livewire/FlightPlanBrief/Tasks/FmsTest.php`. Run the extractor test if its source-field contract changes. After PHP edits, run `vendor/bin/sail bin pint --dirty --format agent`, then Larastan once at the final integration checkpoint. Check the FMS display in both themes and the production Vite build if frontend assets change. Record actual outcomes here when implemented.

### Planning outcome

Traced the source-to-FMS data flow, confirmed Sail is running and the connected development database contains all three fleet models, and identified the misleading FMS label and missing additive storage. This is a documentation-only plan; application code and production data were not changed. Formula, additive values, no-alternate behavior, and rounding remain open business inputs.

Commit message for implementation: `feat: distinguish alternate burn from calculated FMS reserve fuel`

Commit message for this plan: `docs: plan aircraft-specific flight plan reserve fuel`

-------------------------------------------------------

## [ ] Codebase: Improve parsing logic and application boundaries

### Goal

Improve correctness at schedule merge, duty-calendar, and extraction lifecycle boundaries; make saved-result reconstruction and page rendering easier to maintain. Preserve source evidence, explicit UTC/local and fuel units, owner isolation, and existing successful-upload behavior.

### Current implementation

The application already separates extractors, normalization builders, DTOs, infrastructure services, and presenters. Schedule uploads support partial success and cached results; flight-plan results are encrypted and restored through `BuildFlightPlanPageData`. This review found specific weaknesses within those boundaries rather than a need to replace the architecture.

### Problem

Findings below are ordered by impact. They are static source observations; operational impact and fixes still need focused regression coverage.

1. [x] Completed: **High — Make duty-calendar date handling strict and aware of year boundaries.** (2026-11-03) [FlightDutyEvent.php](app/Services/Calendar/FlightDutyEvent.php) resolves yearless dates against the previous, current, and next years, choosing flight-local dates near their UTC endpoints and duty dates near the corresponding local flight boundary. Malformed text and impossible dates return unavailable; round-trip validation preserves valid padded and unpadded source days. Local flight timestamps must be within 14 hours of UTC, duty report cannot follow departure, and UTC flight duration must be positive. OCR duty-release correction advances at most one day, including across New Year, and the user-confirmed maximum duty span is 30 hours. Unit and duty-export feature coverage includes December/January in both directions, midnight crossings, leap days, different local clocks, invalid input, excessive intervals, and exact/over-limit boundaries. Source local-time metadata remains unchanged.

   Validation: Sail focused tests passed (`FlightDutyEventTest` and `ExportFlightDutyCalendarEventTest`: 67 tests, 158 assertions); Pint passed; one Larastan run passed with zero errors. `git diff HEAD --check` passed. Preserved unrelated working-tree changes and the existing staging state.

   Commit message: `fix: resolve duty calendar dates across year boundaries`

2. [x] Completed: **High — Define event identity independently of the full parsed payload.** (2026-11-03) Extracted [ScheduleResultMerger.php](app/Services/Schedule/ScheduleResultMerger.php) from `JcaScheduleProcessor`. Matching uses UTC bounds plus flight number/route and operating/deadhead type; other events use their type, assignment/station/title, and hotel where applicable. Unknown or incomplete identities remain separate, and repeated events within one source retain their multiplicity. Complementary metadata and source summaries merge independently of upload order. Conflicting values become unavailable with preserved alternatives; overlapping/shared-boundary observations of the same flight number with incompatible times/routes remain separate and produce visible, escaped warnings that survive cache reload. Source records retain filenames, original upload positions, MIME/document metadata, and original summaries; each event retains its original source observations. Partial-upload success and existing cache/export behavior are preserved.

   Validation: Sail focused tests passed (54 tests, 403 assertions): merger unit rules, schedule-upload feature tests, and three existing DTO cache/crew/ICS regressions. Coverage includes exact duplicates, metadata/key-order differences, conflicting observations, unrelated flights sharing a timestamp, later legs, reversed uploads, per-type identities, repeated/unknown events, and warning escaping. Pint and the frontend build passed; one Larastan run passed with zero errors. `git diff HEAD --check` passed. Preserved unrelated changes and existing staging state.

   CI follow-up (2026-11-10): The merge's `source_observations` metadata appeared in flight and non-flight ICS descriptions; the formatter now keeps it out of exported descriptions while retaining it in parsed results. The single-event export test uses deterministic airport data and blocks stray HTTP requests. The aircraft delete test assigns three distinct tail numbers to avoid a factory collision. The focused Sail checks passed (54 tests, 238 assertions); Pint passed, and one Larastan run passed with zero errors.

   Commit message: `fix: merge schedule events by semantic identity`

   CI follow-up commit message: `fix: keep merge provenance out of calendar exports`

3. **High — Separate safe upload feedback from exception diagnostics.** [JcaScheduleProcessor.php](app/Services/Schedule/JcaScheduleProcessor.php), `fileFailure()`/`displayedFileFailure()`, passes arbitrary exception messages into `ScheduleExtractor::$failedFiles` and the results modal. Internal paths, parser details, or document fragments can therefore become user-visible when an unexpected exception contains them. Map expected failures to useful public messages/codes and retain unexpected diagnostics in server reporting with request/file-position context. Cover an exception containing a private path or document fragment and verify it is absent from Livewire state and rendered feedback while successful files remain available.

4. **Medium — Make extraction outcomes reflect partial success and persistence failures.** [HandleExtractExecution.php](app/Actions/Extract/HandleExtractExecution.php) ignores returned `failed_files` when completing the request; [ExtractRequestLogger.php](app/Services/Infrastructure/ExtractRequestLogger.php), `complete()`, always records `success`. Separately, [HandleFlightPlanExtraction.php](app/Actions/FlightPlan/HandleFlightPlanExtraction.php) marks success before [FlightPlanBrief.php](app/Livewire/FlightPlanBrief.php) saves the encrypted result. A multi-image partial failure appears fully successful, and a failed result save can leave a successful extraction record despite failed user delivery. Define processing versus delivery outcomes explicitly, retain partial-file counts without storing document text, and place lifecycle ownership at the action that coordinates the relevant persistence boundary. Cover partial success, all-file failure, result-save failure, and retention of the previous brief. Decide whether existing `partial` status denotes in-progress work or a terminal partial success before reusing it.

5. **Medium — Batch uncached airport lookups with bounded concurrency.** [AirportResolver.php](app/Services/Schedule/AirportResolver.php), `resolveMany()`, deduplicates codes but performs every cache miss synchronously in a loop. Each code has its own connection/read timeout and retries, so latency accumulates across a roster. [AirportLookupClient.php](app/Services/Clients/AirportLookupClient.php) already pools ICAO requests, while the schedule path supports both IATA and ICAO. Extend the existing client boundary to batch both code types with a concurrency limit, resolve cache hits first, and preserve per-code found/missing/unavailable outcomes and their current TTLs. Extend `AirportResolverTest` and client coverage for mixed codes, cached hits, one provider failure, and bounded batch size; use deterministic HTTP fakes rather than wall-clock timing assertions.

6. **Medium — Give persisted flight-plan hydration an explicit home and compatibility contract.** [FlightPlanResultSerializer.php](app/Services/FlightPlan/FlightPlanResultSerializer.php) only writes the payload wrapper; [BuildFlightPlanPageData.php](app/Actions/FlightPlan/BuildFlightPlanPageData.php) also reconstructs the full domain DTO, handles legacy aliases, and repeats field mapping present in [BuildFlightPlanData.php](app/Actions/FlightPlan/BuildFlightPlanData.php). New fields require coordinated changes across extraction, serialization, and page reconstruction. Move persisted-payload hydration into the existing serialization/domain boundary, reuse the established section builders, and keep page-data assembly focused on presentation input. Add an explicit schema version and supported legacy behavior if the persisted format evolves. Verify fresh-extraction/save/reload parity, legacy `envelope` handling, unknown preliminary status, malformed optional sections, and retention of valid source quantities/evidence. Do not collapse the different validation needs of extracted and persisted data into one permissive mapper.

7. **Low — Reuse the current brief and view model within one Livewire request.** [FlightPlanBrief.php](app/Livewire/FlightPlanBrief.php), `hydrate()`, task validation, and `render()` can independently load the same encrypted payload; `currentViewModel()` rebuilds the DTO and presenters on each call. Reuse one result/model per request, with explicit invalidation after upload, clear, or result-key changes. Preserve cross-request stale-tab checks and authorization. Use existing navigation/lifecycle tests to verify the rendered model changes immediately after replacement/clear and stale keys still redirect; add a focused dependency call-count assertion where repeated reconstruction is actually exercised. Keep the existing presenter boundaries rather than introducing a second presentation system.

### Review outcome (2026-10-26)

- Reviewed schedule input/OCR, multi-source processing, airport enrichment, extraction logging, flight-plan normalization/storage/restoration, Livewire lifecycle, calendar exports, and representative related tests and offline-fuel JavaScript. This was a targeted static review, not an exhaustive security audit or runtime performance measurement.
- Recorded seven improvement areas with concrete source references and regression expectations. No application code, dependencies, schema, or tests changed. Existing OCR configuration and architecture-test tasks remain separate; this task does not authorize dependency installation.
- `.ai/rules` is absent. Applied `AGENTS.md` and the Laravel best practices skill. Documentation-only scope uses the Sail prerequisite exception; tests, Pint, and Larastan were not run. `git diff --check -- TODO.md` passed.
- Preserved pre-existing changes in `TODO.md`, `CREW_BIDS.md`, and `.nvmrc`. Implementation remains pending; this review completes the requested documentation only.

Commit message for this review: `docs: record codebase logic and organization improvements`

## B. Make OCR resolution configurable
You're currently rendering at 200 DPI.
That's reasonable for many documents, but flight schedules can contain small text, especially aircraft registrations, flight numbers, and timestamps.
I would make DPI configurable, with 300 as an option for difficult documents.

## Don't force PSM 6 for every document
Your current command:
[
    $tesseract,
    $imagePath,
    'stdout',
    '--psm', '6',
]


PSM 6 assumes a single uniform block of text.
That can be effective for flight plan sections, but schedules with multiple columns or complex layouts may benefit from PSM 3 or 4.
I'd make page segmentation mode configurable per extraction call.

# Completed Tasks

## [x] Completed: Review page responsiveness with Laravel Debugbar

Outcome (2026-12-08). Reviewed 185 local server request captures. Crew Bids had a median page load of 20.45 s across six captures. Its six Livewire refreshes had a median of 13.38 s. Isolating prediction polling and deferring collapsed trip and pay details are the first opportunities. Pay Audit had a median page load of 6.57 s across 18 successful captures and a median of 3.98 s across 59 Livewire updates. Opening a review rebuilds the report and preparation data. Isolating review forms and sharing evidence reads across the selected range and contract months would reduce repeated work.

Validation. Elevated Sail read the stored Debugbar profiles. Schedule, new logbook entry, and Flight Time had medians of 5.86 s, 6.29 s, and 5.51 s. Four earlier Pay Audit and Flight Time responses failed because the local SQLite database lacked `logbook_entries.duplicate_of_entry_id`. Sail confirmed the migration has run, and later requests to both pages succeeded. Timings include local boot and Debugbar overhead. Browser paint, interaction timing, and viewport layout were outside this review.

Commit message `docs: record Debugbar responsiveness findings`

## [x] Completed: Align Reports page margins and tab order

Outcome (2026-12-08). Pay Audit now uses the same centered width and responsive padding as Flight Time and Delay History. The shared tabs appear in this order when available: Flight Time, Pay Audit, Delay History.

Validation. All 43 focused tests passed in an isolated Sail run, and Pint passed for the navigation test. Larastan reported four errors in concurrent Pay Audit preparation work.

Commit message `fix: align report page margins and tab order`

## [x] Completed: Replace grouped pilot navigation with direct destinations

Outcome (2026-12-03). Schedule, Flight Brief, Logbook, Bids, and Delay Reports have direct links in the signed-in header. On narrow screens, the same links appear in a compact row beneath Search and Account. Theme, profile, bid preferences, pay adjustments, administration, support, and sign-out share the Account menu. The Demo label now appears on Flight Plan Brief. Existing route permissions, saved-release links, delay history, and the legacy extractor fallback continue to work. Updated the lifecycle navigation and UI references. [Pilot navigation](pilot-flight-lifecycle/FEATURES_NAVIGATION.md)

Validation. Sail ran 20 focused PHP tests with 155 assertions and 69 Crew Bids JavaScript tests. Pint, the Vite production build, and one Larastan run passed. A headless Chrome preview of the rendered header verified the destination row, Account disclosure, and Escape focus return at 320, 390, 1024, and 1280 pixels across light and dark. Documentation links and whitespace checks passed.

Commit message `refactor: put pilot destinations directly in the header`

Follow-up. Restored the signed-in user's name and chevron as the menu trigger. The bid seat appears under the name where there is room, and long names truncate in the header with the full name available to assistive technology and inside the menu. Three focused Sail tests and the production build passed. Headless Chrome verified the long-name layout and menu focus at 320, 390, 1024, and 1280 pixels.

## [x] Completed: Pilot flight lifecycle Phase 2 — Fly

Outcome (2026-12-03). Delivered Phase 2 on `pilot-flight-lifecycle`:
- **Save to timeline** stores release revisions that link to a leg only on an established match and keep the selected release.
- **Saved releases** lets a pilot review, delete, and reopen releases, with delay report links.
- **Fly → Logbook** adds drafts, immutable confirmed revisions, amendments with a reason, OOOI times, separate totals, and CSV export.
- A reviewed LogTen Pro tab import.
- **Search flights** now covers releases and confirmed logbook entries.

The step-by-step outcomes, validation, and open items are recorded in [FEATURES_IMPLEMENTATION.md](pilot-flight-lifecycle/FEATURES_IMPLEMENTATION.md#phase-2-fly).

Validation. Through Sail, 51 new tests and 318 related existing tests passed. One existing upload test was skipped because its private fixture is not available. A regression in the brief's Livewire snapshot was fixed. Pint passed. Larastan reported zero errors after fixing 19 findings. Remaining gaps include MySQL concurrency and query plans and a browser check across viewports and themes.

Commit message `feat: save releases to the timeline, add the pilot logbook with LogTen import, and search releases and logbook entries`

Private LogTen verification (2026-12-04). All 1,646 source records matched the UTC preview in an empty in-memory logbook. The review showed 1,635 New and 11 Needs review. No records were applied. The private verification and six synthetic import tests passed through Sail with 92 assertions. [Phase 2 verification](pilot-flight-lifecycle/FEATURES_IMPLEMENTATION.md#phase-2-outcome-2026-12-03)

Follow-up commit message `docs: reconcile private LogTen preview counts`

### Browser acceptance results (2026-12-05)

**Goal.** Record the current keyboard, responsive-layout and theme acceptance results for Saved releases, Logbook, the entry editor, LogTen import review and Search flights.

**Initial browser result.** This is a partial acceptance record, stopped at the owner's request. Placeholder contrast failed in Logbook and Search flights. The existing-entry editor passed the exercised checks. Saved-release and import-review coverage remained blocked. At this checkpoint none of the suggested fixes below had been implemented; see the follow-up outcome below for the current implementation and verification status. This is not complete Phase 2 browser sign-off.

**Session and evidence.** Used the connected Chrome tab on the same local app origin, with exact CSS viewports of 1440 × 900 and 390 × 844. App interactions used keyboard focus traversal, Enter, Escape and text entry; theme changes used the app's account-menu selector. First-letter selection worked for native selects; arrow-key behavior was not established. Initial System mode rendered dark; explicit Light and Dark settings were subsequently exercised, and System mode and the normal browser size were restored. No records were saved, confirmed, amended, deleted, relinked or imported, and no active brief was replaced. No new preview was uploaded. The deployed local commit SHA and Chrome version were not captured; the GitHub branch used for this documentation is not evidence of the exact browser build tested.

**Privacy.** This record excludes flight details, remarks, record identifiers, account details and screenshots of private records. Matching searches below refer to an existing record without publishing its query.

#### Acceptance matrix

Pass means the stated checks passed for the existing data exercised. Fail means an observed issue exists even if other checks passed. Blocked means required coverage could not be completed; it is not a demonstrated application defect. Partial coverage and remaining prerequisites are detailed below.

| Screen | Desktop light, 1440 × 900 | Desktop dark, 1440 × 900 | Mobile light, 390 × 844 | Mobile dark, 390 × 844 |
| --- | --- | --- | --- | --- |
| Saved releases | Blocked, partial | Blocked, partial | Blocked, partial | Blocked, partial |
| Logbook | Fail, partial | Fail, partial | Fail, partial | Fail, partial |
| Existing-entry editor | Pass | Pass | Pass | Pass |
| LogTen import review | Blocked | Blocked | Blocked | Blocked |
| Search flights | Fail | Fail | Fail | Fail |

The Logbook and Search flights failures are the placeholder contrast findings below; their exercised functional interactions worked. The import review was not reached in any combination. Its blocker was established at the upload entry point, not through four completed review-screen tests. Saved releases' native-dialog limitation was observed on desktop in rendered dark mode; it was not reopened in the other combinations after it stalled the connection.

#### Confirmed findings: placeholder text contrast

**Problem.** The Aircraft filter example in Logbook and the query-field examples in Search flights have insufficient contrast against their input backgrounds. Labels and entered values remained readable. For this acceptance check, the normal-text criterion was at least 4.5:1; placeholder text is not exempt merely because the field also has a label.

The observed computed colors were:

| Theme | Placeholder color | Input background | Calculated contrast |
| --- | --- | --- | --- |
| Light | `oklch(0.707 0.022 261.325)` | `rgb(255, 255, 255)` | Approximately 2.60:1 |
| Dark | `oklch(0.551 0.027 264.364)` | `oklch(0.278 0.033 256.848)` | Approximately 3.04:1 |

Ratios were calculated from computed CSS colors by converting OKLCH through OKLab to linear sRGB and using relative luminance. They are color calculations, not screenshot pixel estimates or a full accessibility audit. Both screens' colors were measured at desktop size; Search flights' same colors were also directly checked at mobile size. The mobile Logbook contrast rating uses the observed shared appearance and desktop measurement; an independent mobile color capture remains useful in the follow-up.

Reproduction starts with the named page freshly loaded, focus at the start of the document, the stated viewport set and the stated theme already selected. Tab counts describe the observed navigation order and can change if navigation or feature access changes.

| Finding | Screen / route | Viewport | Theme | Exact keystrokes | Expected | Observed |
| --- | --- | --- | --- | --- | --- | --- |
| Contrast 1 | Logbook, `/logbook` | 1440 × 900 | Light | `Tab ×14` to Aircraft (tail), leave blank | Placeholder at least 4.5:1 | Approximately 2.60:1 |
| Contrast 1 | Logbook, `/logbook` | 1440 × 900 | Dark | `Tab ×14` to Aircraft (tail), leave blank | Placeholder at least 4.5:1 | Approximately 3.04:1 |
| Contrast 1 | Logbook, `/logbook` | 390 × 844 | Light | `Tab ×14` to Aircraft (tail), leave blank | Readable placeholder at least 4.5:1 | Same low-contrast appearance; desktop color measurement 2.60:1 |
| Contrast 1 | Logbook, `/logbook` | 390 × 844 | Dark | `Tab ×14` to Aircraft (tail), leave blank | Readable placeholder at least 4.5:1 | Same low-contrast appearance; desktop color measurement 3.04:1 |
| Contrast 2 | Search flights, `/flights/search` | 1440 × 900 | Light | `Tab ×9` to Flight number, leave blank | Placeholder at least 4.5:1 | Approximately 2.60:1 |
| Contrast 2 | Search flights, `/flights/search` | 1440 × 900 | Dark | `Tab ×9` to Flight number, leave blank | Placeholder at least 4.5:1 | Approximately 3.04:1 |
| Contrast 2 | Search flights, `/flights/search` | 390 × 844 | Light | `Tab ×9` to Flight number, leave blank | Placeholder at least 4.5:1 | Approximately 2.60:1 |
| Contrast 2 | Search flights, `/flights/search` | 390 × 844 | Dark | `Tab ×9` to Flight number, leave blank | Placeholder at least 4.5:1 | Approximately 3.04:1 |

**Suggested correction, not implemented.** Darken light-theme placeholders and lighten dark-theme placeholders until each passes against its actual input background. Start by reviewing the shared [text input component](resources/views/components/text-input.blade.php), [app styles](resources/css/app.css), and the [Logbook view](resources/views/livewire/logbook.blade.php). These are investigation locations, not a source-code root-cause finding. Preserve persistent visible labels and distinguish examples from entered values. Recheck both themes and viewports after the styling change; do not replace this with assertions that merely mirror CSS classes.

#### Exercised workflows and coverage limits

| Screen | Observed behavior | Remaining coverage / prerequisite |
| --- | --- | --- |
| Saved releases, `/flight-plan-brief/saved` | Reached from Flight Plan Brief by keyboard. Available release status and unmatched state were readable. Open in brief and Delete were reachable in all four combinations, with focus indicators and no page-width overflow observed. | Need suitable linked and revised releases to verify their state and ordering display. Opening a release could replace the active brief, so it was not activated. Native confirmation cancellation and trigger-focus return remain unverified. |
| Logbook, `/logbook` | Type, Status and Aircraft controls were reached by keyboard. Simulator and Draft selections and a synthetic nonmatching tail filter updated the list; filters were cleared. Focus stayed on the edited filter during updates. Existing row links opened an entry. | The available totals contained only flight entries. Need simulator and non-flying records to verify distinct totals and enough entries to expose pagination. Not every select option was exercised; native-select arrow behavior remains unverified. |
| Existing-entry editor | Tabbed through the entire existing linked entry in each combination without changing its values. Labels and order were clear, including UTC date, actual OUT/OFF/ON/IN, durations, role/counts and final actions. Planned schedule references were explicitly separated from actual times. Focused controls scrolled into view. | Pass is limited to the existing-entry form and read-only traversal. New-entry and other prefill variants were not independently exercised. No save, confirmation, amendment or unlink was performed. |
| LogTen import review | Followed Logbook → Import LogTen Pro. The destination exposed the upload form and no accessible existing-preview link. | Need an existing preview reachable through the UI. Outcome filters, review reasons, pagination, keyboard selection, eligible-row counts and totals were not exercised. No preview was uploaded, applied or discarded. This does not establish that no preview exists in storage. |
| Search flights, `/flights/search` | Opened from the header. Submitted an existing-flight query with Enter, verified matching source labels, observed a linked Schedule/Logbook flight grouped once, and followed its Logbook source to the expected entry. A valid synthetic no-results query (`9999`) showed the empty state, and Clear reset the query in all combinations. | Fail reflects contrast, not the matching/grouping/source-link workflows. Not every filter combination or source destination was tested. Query submission/Clear performs page navigation and restarts focus traversal; result-focused restoration was not established. |

**Cross-screen observations.** No keyboard trap, skipped control in the traversed editor, or page-width overflow hiding controls was observed in the exercised paths. Focused control bounds stayed within the tested viewport. This is not a guarantee that every focus-ring pixel, native date-picker segment or unvisited overlay was checked. The account menu closed with Escape and returned focus to its trigger.

#### Browser limitation: native release confirmation

On the freshly loaded Saved releases page at 1440 × 900 in rendered dark mode, `Tab ×10`, then `Enter` on Delete opened a native JavaScript confirmation. Expected behavior was cancellation with `Escape` and focus returning to Delete. The browser connection timed out dispatching the opening key and then refused further keyboard input while the native dialog was active. Its fallback dismissal attempt also timed out. The owner cancelled the dialog and logged in again; the remaining checks then resumed.

This is a browser-tool blocker, not evidence that the application cannot cancel the dialog. No deletion was confirmed. Cancellation and return focus must be checked manually in Chrome, in all four combinations. Do not repeat the stalled automation path against private records.

#### Suggestions and stopping point

1. **Fix the confirmed contrast issue first.** Verify the actual rendered placeholder colors after the change, retain visible labels, and repeat the affected Logbook/Search checks in both sizes and themes.
2. **Prepare a reusable synthetic acceptance dataset separately.** Include linked/unmatched and ordered/unordered release revisions, flight/simulator/positioning/ground entries, enough rows for pagination, and an import preview containing selectable eligible rows plus duplicate, changed, invalid and review cases. Creating this dataset is follow-up work, not part of the read-only session.
3. **Make an existing preview discoverable if needed.** First establish whether one exists and whether the account can access it. If it exists but cannot be resumed from Import LogTen Pro, consider an owner-scoped Resume preview link with a clear status. Do not assume the missing link proves a feature defect.
4. **Finish the blocked import checks without applying or discarding.** Exercise outcome filters, reasons and pagination; toggle an eligible row and select/clear eligible rows with the keyboard; verify counts and displayed totals against the synthetic preview. Check focus after each update and stop before persistence actions.
5. **Complete the native-control checks manually.** Verify select arrow keys, confirmation Escape/Cancel and trigger-focus return. Consider an application dialog only if manual testing establishes a usability defect; replacing native confirmation solely to accommodate the browser tool is not a current recommendation.
6. **Capture build provenance and close the release gate only after retest.** Record the served commit/build and browser version, collect only privacy-safe evidence, and update the pending Phase 2 browser checkpoint when contrast fixes and blocked cases are actually verified.

**Initial documentation validation.** Reviewed the report against the recorded browser observations, retained the existing historical test results as historical evidence, checked relative repository links and the documentation-only diff, and excluded private flight/account data. That initial commit changed no application behavior, PHP, JavaScript, CSS, dependencies or data. Application tests, Pint and Larastan were not run for the initial documentation-only update.

Documentation commit message: `docs: record partial Phase 2 browser acceptance results`

#### Follow-up: contrast fix and acceptance setup

**Outcome (2026-12-05, America/Anchorage).** Followed up [PR #16](https://github.com/dm1988/k4-parser/pull/16) against `pilot-flight-lifecycle` at `d95ca8bd6e237ce33e626735161ca5db90e1f6fb`. Preserved the initial browser results above as historical evidence. The owner authorized direct PHP tooling instead of Sail for this task; repository-wide instructions were not changed.

**Contrast fixed in source.** The shared input now uses `placeholder:text-gray-500` on white and `dark:placeholder:text-gray-400` on gray-800. Calculations from the production build's actual Tailwind tokens give approximately **4.84:1 light** and **5.64:1 dark**, exceeding the 4.5:1 criterion. This also covers the blank new-entry OOOI examples. These are built-color checks, not a post-deployment browser pass.

**Synthetic setup implemented.** `pilot:seed-acceptance {email}` prepares an existing, empty `.test` account in `local` or `testing` only. It requires the account's existing lifecycle access, refuses existing lifecycle records and repeat runs, and creates everything transactionally. It never creates credentials, grants permissions, changes another pilot's data or applies/discards the generated preview. It is not registered in `DatabaseSeeder`; no schema or dependency changes are required.

The prepared account has two schedule legs, four releases (selected/newer, older linked, an unordered trip and unmatched), 51 confirmed one-hour flights, a two-hour simulator entry, 30 minutes of positioning, 15 minutes of ground, a standalone draft and an amendment draft. Logbook has a second page and confirmed totals remain Flight 51:00, Simulator 2:00, Positioning 0:30 and Ground 0:15. The unlogged leg permits checking schedule prefills without confirming an entry.

A synthetic tab file goes through the existing normalizer and preview action. The resulting 106-row preview contains 101 new, one already imported, one changed, one possible duplicate, one needs review and one invalid record. Initially 101 rows are selected: Flight 100:00 and Simulator 2:00. Selecting the changed row makes 102 selected and Flight 102:00; adding the possible duplicate makes 103 selected and Flight 103:00. The second preview page has six rows. The existing upload page already lists the owner's recent imports, so a second resume feature was unnecessary.

**Additional browser observations.** All Logbook type and status choices could be selected by first-letter keys and cleared on desktop dark. A text-field caret responded to ArrowLeft, but native-select arrow attempts still did not change the choice. The blank new-entry form exposed clear UTC and OOOI labels and OUT was reached without editing or saving; its served dark placeholder color was still the old color. The live account still had only flight totals, no Logbook pagination and no preview available from the upload page. No build/commit metadata was exposed by the page. The normal viewport was restored; no record or theme was changed by this follow-up browser pass.

**Validation.** All **53 focused tests passed (405 assertions)**: the 12 new command/fixture cases plus `LogbookImportTest`, `LogbookEntryTest`, `SavedFlightReleaseTest` and `FlightSearchTest`. New cases verify environment/account/existing-data guards, unchanged account access and other records, replay refusal, preview reasons, pagination, selection counts and exact totals, clear/individual selection, an unapplied preview, recent-preview links, separate logbook totals and linked-source grouping. Tests used isolated in-memory SQLite. The production Vite build, changed-file Pint, the single focused Larastan pass (zero errors) and whitespace checks passed. Composer and npm lockfiles were unchanged.

**Setup before final browser retest.** Pull this PR branch into the checkout serving the original browser origin and rebuild its assets. Use a dedicated `.test` account that already has lifecycle access and no lifecycle records; establish its credentials through the normal account workflow. Do not use the private pilot account or a production database. Then run:

```sh
php artisan pilot:seed-acceptance acceptance@example.test
```

Use that checkout's Sail wrapper if applicable. Substitute the dedicated account's actual `.test` address. Sign the browser into it, then open Logbook → Import LogTen Pro → Acceptance synthetic.

| Remaining PR #16 item | Current status | Required to close browser acceptance |
| --- | --- | --- |
| Placeholder contrast | Source fixed; built-color calculations pass | Rebuild/reload the served app and measure both sizes/themes, including mobile Logbook and the blank new-entry form |
| Reusable acceptance data | Implemented and tested | Run setup for the dedicated local account and use it in the connected browser |
| Existing-preview discovery | Existing Recent imports feature verified with prepared data | Reach the generated preview from the upload page in the connected browser |
| Import filtering, pagination, counts and totals | Automated Livewire checks pass without applying/discarding | Keyboard and visual checks in all four combinations, including individual selection and focus after updates |
| Native selects and confirmations | First-letter selection works; native arrow/confirmation checks remain unverified | Manually check arrows and Escape/Cancel with trigger-focus return in Chrome, using synthetic records |
| Build provenance and release gate | Source base and local validation recorded | Record the actual served commit/browser version after pulling; retain the pending browser checkpoint until retest succeeds |

The implementation and automated checks are complete for this follow-up; **the four-combination browser release gate remains open**. This working checkout is separate from the machine serving the connected browser's localhost, so the source changes and synthetic data have not been applied to that app by this run. Historical matrix cells above were not converted into post-fix passes.

Follow-up commit message: `fix: improve input contrast and prepare pilot lifecycle acceptance data`



## [x] Completed: Pilot flight lifecycle Phase 1 — Plan

Outcome (2026-12-03). Delivered the Phase 1 release checkpoint on `pilot-flight-lifecycle`: Plan, Fly, and Review navigation, the persistent pilot-owned schedule with reconciliation review, private schedule ICS downloads with stable event UIDs, and Search flights. Existing award and extractor exports are unchanged. The step-by-step outcomes, validation, and open items are recorded in [FEATURES_IMPLEMENTATION.md](pilot-flight-lifecycle/FEATURES_IMPLEMENTATION.md#phase-1-plan).

Validation. Through Sail, 42 new tests (241 assertions) and 203 related existing tests (1,213 assertions) passed. Pint passed. Larastan reported zero errors after fixing 17 findings. Remaining gaps: MySQL concurrency and query plans, a browser check across viewports and themes, and the follow-ups that were not built.

Commit message `feat: add persistent pilot schedule, Plan/Fly/Review navigation, schedule ICS, and flight search`

## [x] Completed: Plan the pilot lifecycle UI and UX

Outcome (2026-12-03). Documented [FEATURES_UI_UX.md](pilot-flight-lifecycle/FEATURES_UI_UX.md) using the existing signed-in layout, palette, theme selector, Blade components, and Livewire interactions as references. Specified desktop and mobile navigation, bid and award handoffs, the schedule agenda, roster change review, calendar actions, and flight search. Included accessibility and theme checks and defined the patterns that carry forward into Fly and Review. Linked the UI plan from implementation, navigation, and search.

Commit message `docs: plan the pilot lifecycle UI and UX`

## [x] Completed: Consolidate the implementation into three phases

Outcome (2026-12-03). Created [FEATURES_IMPLEMENTATION.md](pilot-flight-lifecycle/FEATURES_IMPLEMENTATION.md) as the branch rollout plan. Plan delivers the persistent schedule, calendar export, and schedule search. Fly adds saved release revisions, the logbook, and LogTen Pro imports. Review adds reports and audits and completes the cutover. Each phase has ordered work and release checkpoints. Replaced the earlier five-phase outline and linked the related feature documents.

Commit message `docs: consolidate the flight lifecycle implementation plan`

## [x] Completed: Plan global flight search

Outcome (2026-12-03). Documented [FEATURE_GLOBAL_SEARCH.md](pilot-flight-lifecycle/FEATURE_GLOBAL_SEARCH.md) with flight number, departure, destination, tail number, and date filters. The plan defines source-specific matches, permission-aware results, linked flight grouping, and a rollout from the durable schedule to saved releases and confirmed logbook entries. Linked the plan from navigation and implementation. Verified local documentation links and whitespace.

Commit message `docs: plan global flight search`

## [x] Completed: Define Plan, Fly, and Review navigation

Outcome (2026-12-03). Documented the proposed pilot navigation in [FEATURES_NAVIGATION.md](pilot-flight-lifecycle/FEATURES_NAVIGATION.md). Plan contains Bidding and Schedule. Fly contains Dispatch and Logbook. Review contains Reports and Audits. The document maps existing routes, places delay capture in Dispatch and saved delay reports in Review, and covers permission-aware defaults and links between workflows. Linked the navigation plan from the other feature documents.

Commit message `docs: define plan fly review navigation`

## [x] Completed: Document the pilot logbook and LogTen Pro import

Outcome (2026-12-03). Proposed `feature/pilot-flight-lifecycle` and grouped the three feature documents in `pilot-flight-lifecycle/`. [FEATURE_LOGBOOK.md](pilot-flight-lifecycle/FEATURE_LOGBOOK.md) defines manual and linked flight logging, revisions, exports, and LogTen Pro import preview, field mapping, duplicate handling, and confirmation. The private example contained 1,646 records across 281 columns. The inspection verified its trimmed header names, multiline records, date and time shapes, source key coverage, and simulator rows. Updated the feature documents and TODO links to their new locations.

Commit message `docs: specify logbook and LogTen Pro import`

## [x] Completed: Review the end-to-end pilot flight lifecycle plan

Outcome (2026-12-03). Reviewed the current bid and award, roster extraction, Flight Plan Brief, delay history, aircraft, and fleet storage with Laravel Boost and the Laravel best practices skill. Updated [FEATURE_BRIDGE.md](pilot-flight-lifecycle/FEATURE_BRIDGE.md) with the current workflows and [FEATURES_END_TO_END.md](pilot-flight-lifecycle/FEATURES_END_TO_END.md) with the proposed Eloquent model, source-specific reconciliation, authorization boundaries, and phased branch cutover. The plan gives each pilot’s leg a stable identity and preserves the proposed baseline, accepted schedule, release revisions, and confirmed logbook facts. The first branch milestone connects the bid or award workflow to roster reconciliation and a stable calendar export.

Validation. Boost confirmed the current local SQLite schema and flight table constraints. The focused Sail baseline passed 53 tests with 306 assertions across bid awards, roster merge, saved briefs, delay history, and fleet events. Larastan passed in one run with zero errors. Local documentation links and whitespace checks passed.

Commit message `docs: define the end-to-end pilot flight lifecycle`

-------------------------------------------------------

## [x] Completed: Schedule: Recognize the NGO–CVG deadhead screenshot

Goal: Extract the flight route in `IMG_0532.jpeg` instead of creating a layover.

Problem addressed: OCR returns `NGO - CvG | DH 77v`. The uppercase-only route matcher rejected `CvG`, and the layover fallback treated the rest of the line as a hotel name.

Current implementation: Accept mixed case airport codes when the route is followed by a pipe and a recognized crew position, and normalize the airport codes to uppercase. Preserve the existing DH/deadhead duty classification and hotel detection. No OCR settings or source image changes. This correction does not recover the flight number or aircraft model that OCR also misreads in this image.

Validation (2026-11-19): The route regression failed before the fix. All 52 focused parser, schedule/export, and supplied-JPEG upload tests passed (366 assertions), including mixed case routes, preserved hotel names, and the real Livewire upload/OCR/parser/cache flow retaining NGO–CVG, DH, N779CK, and the November 27–28 UTC timestamps. Pint passed; the single Larastan pass passed with zero errors. Existing unrelated TODO.md edits were preserved.

Commit message: `fix: recognize mixed case OCR flight routes`

## [x] Completed: Polish cloud status and compact save badges

Goal: Make save/report status scannable while keeping the header compact on mobile.

Current implementation: The status button uses a cloud with a green check only when the local workspace is saved and the current order matches the confirmed Kalitta report. Local edits, pending requests and differing reports use a cloud-upload icon with amber feedback; local edits and requests pulse the dot with reduced-motion support. Unconfirmed reports remain neutral. Desktop shows a soft emerald Saved badge and a muted slate Uploaded badge for matching reports, with separate unsaved, differing and unconfirmed labels. Below the small breakpoint, only the cloud is visible; tapping or keyboard activation opens the existing diagnostic card. The card retains local-save and report timestamps, details and distinct colored badges. Bid-list access and popover dismissal/focus behavior are preserved.

Problem addressed: Plain status lines and document icons took header space and were harder to distinguish at a glance.

Validation: Elevated Sail was available. All three focused PHP rendering/status tests passed (34 assertions), including Uploaded only for a matching current order and its absence for differing or unconfirmed reports. All 57 crew-bid JavaScript tests, the final production Vite build, Pint and the single Larastan pass (zero errors) passed. Whitespace checks passed. Concurrent edits and staging were retained; the required dirty-file Pint runs also normalized imports/spacing in four concurrently edited employee-bid files. No full suite, manual browser/touch review or live portal operation was performed.

Commit message: `ui: polish cloud status with saved and uploaded badges`

## [x] Completed: Split bid list access from status details

Goal: Keep quick access to My bid list while making local-save and Kalitta report details available by click or keyboard, without relying on hover.

Current implementation: Divided the header control into two sibling buttons with a subtle divider. The left segment retains the cart, count, drawer opening and return-focus behavior. The right segment retains the local/Kalitta icons and labels, adds a disclosure chevron and opens a nonmodal status popover. It refreshes the relative local-save description, shows the exact recorded local timestamp in UTC and displays the validated report-check timestamp/status from the existing Kalitta snapshot. Missing timestamps remain unavailable. The panel supports keyboard activation, focus on opening, Escape/Close focus restoration, outside-click dismissal and dismissal when focus leaves the control. Opening the drawer closes the popover without stealing focus. Delayed focus is cancelled after closure or component destruction. Responsive widths, dark mode, visible focus and accessible status descriptions are retained. Opening status details sends no request and performs no save, report fetch or submission.

Problem addressed: The entire control previously opened the drawer, so clicking its status labels could not reveal report details independently.

Validation: Elevated Sail was available. All 56 crew-bid JavaScript tests passed, including independent actions, dismissal/focus behavior, delayed-focus cancellation, unavailable timestamps and timezone-to-UTC conversion. All four focused PHP rendering/status/save-timestamp tests passed (49 assertions), including the recorded report time inside the popover and unchanged saved revision/submission state. Pint, the production Vite build, the single Larastan run (zero errors) and staged/unstaged whitespace checks passed. Preserved unrelated changes and staging. No full suite, manual browser/touch review or live portal operation was performed.

Commit message: `ui: split bid list access from save and submission details`

## [x] Completed: Distinguish local saves from Kalitta submission status

Goal: Explain whether the bid list is saved locally and whether its order matches the last confirmed Kalitta report, with clear actions for incomplete states.

Current implementation: Replaced the anonymous status dot with document/sync/warning icons and a Local label, alongside a separate paper-plane icon and Kalitta label inside My bid list. Local saves turn green after confirmation. Kalitta is green only when the current ordered choices match the owner's validated report snapshot, amber when the list differs, and neutral when no usable report is available. The drawer explains automatic local saving, retry/recovery, the UTC report-check time and the Review / Copy → Submit to Kalitta path when submission is enabled. Tooltips and accessible announcements describe both states. The corrected shared unsaved-change helper reads the backend property with `$wire.$get('dirty')`, and review/copy/submission controls use it, including protection after failed requests. Saved choices, portal evidence and submissions retain their existing ownership and persistence rules.

Problem addressed: Livewire 4.4.8 reserves `$wire.dirty` as an alias for its built-in `$dirty` function. Treating that function as the application's boolean property made the indicator permanently amber and disabled review actions even after successful saves. The old dot also gave no visible distinction between local saving and Kalitta submission.

Validation: Elevated Sail was available. Recent Debugbar request data showed a successful crew-bids response with no server exceptions. A regression using the installed Livewire proxy first reproduced the saved-to-unsaved misclassification, then passed with the corrected access. All 49 crew-bid JavaScript checks passed, including enabled clean-state review actions and disabled unsaved/failed-state actions. All 55 focused PHP integration tests passed (269 assertions), covering local/report status, draft changes, uncertain attempts, source isolation, page data, save timestamps, failed saves, conflicts and submission UI. Pint, the production Vite build and whitespace checks passed. The single Larastan run found two annotations in the earlier resolver helper; removed that helper and documented the encrypted attribute's exception at its actual access boundary. All 39 affected tests passed afterward (169 assertions). Analysis was not rerun under AGENTS.md's once-per-task rule. Preserved unrelated changes and staging. No full suite, manual browser review or live portal operation was performed.

Commit message: `fix: clarify local save and Kalitta submission status`

## [x] Completed: Sort by user submitted bid order

Goal: Sort line cards by the user's last report-matched Kalitta bid order while keeping submitted and editable ranks distinct.

Current implementation: Added Submitted bid order to CrewBidSort and the dropdown. An owner/workspace/package/seat-scoped resolver validates the latest attempt's matched status, report-check time, authenticated context, local revision and ordered line/report-number mapping. New reviews also bind the package fingerprint and payload hash; existing matched reviews retain their context/revision binding. Newer uncertain or nonmatching attempts invalidate older matches, while unattempted reviews do not replace them. Submitted choices appear first by original rank, followed by natural Line ID order. Eligibility, filters and tabs preserve rank gaps without adding missing cards. Cards show Submitted #N separately from Selected #N, with a UTC report-check timestamp above the list. Missing or unreadable evidence disables the option; losing the source resets Best match with a notice. The dropdown width remains bounded. Rendering and Add all matching share the server-resolved order, and sorting leaves saved ranks, copy output, save timestamps and portal state unchanged. No migration, credentials or portal request is needed; uncaptured manual portal bids still require separate read-only retrieval.

Problem addressed: The editable saved list can differ from the submitted order, so its ranks cannot establish what Kalitta last received.

Validation: Elevated Sail was available. All 85 focused PHP integration tests passed (451 assertions), covering submitted/draft ranks, filtering, flying/reserve tabs, unavailable lines, natural ordering, ambiguous attempts, owner/context isolation, legacy reviews, context changes, bulk-add, existing sorts/pay goals and save status. The real reviewed-submission regression proves its matched record supplies the source. All 48 crew-bid JavaScript tests, the production Vite build, Pint and whitespace checks passed. The single Larastan run reported a redundant nullsafe access under null coalescing and missing decryption-exception documentation at the encrypted model boundary. Both were corrected, then all 37 affected tests passed again after formatting (151 assertions); analysis was not rerun under AGENTS.md's once-per-task rule. Preserved concurrent document edits, working-tree changes and staging. No full suite, manual browser review or live portal operation was performed.

Commit message: `feat: sort crew bid lines by last submitted Kalitta order`

## [x] Completed: Plan crew bid access roles

### Goal

Define who can see K4 Bids in navigation, open its route, save a private bid list, and manage shared packages.

### Current implementation

`User::canUseCrewBids()` grants access to verified admins or, when configured, all verified users. Both nav layouts use that method; `/crew-bids` also has the feature and authorization middleware. Package management is admin-only. The Users resource cannot currently assign a crew-bid-specific grant.

### Problem addressed

The existing all-users switch cannot give selected ordinary users access without opening the workspace to every verified user. The current crew-bid access check also does not consider `is_active`.

Outcome (2026-11-10): The user chose explicit per-user crew-bid grants plus existing admin access, with package management remaining admin-only. Documented the access matrix, route/nav behavior, grant management, rollout, and focused validation in CREW_BIDS.md. This was a documentation-only plan; no access behavior or account data changed. Implementation is recorded in the following task.

Commit message: `docs: plan explicit crew bid access grants`

## [x] Completed: Implement crew bid access roles

### Goal

Give selected ordinary users access to K4 Bids in navigation and at its direct route, while keeping package management with existing admins.

### Current implementation

Before this change, verified admins or every verified user under `features.crew_bids.for_all_users` could enter the workspace. The Users resource had no crew-bid grant control, and inactive accounts were not excluded by the crew-bid gate.

### Problem addressed

The all-users switch could not grant access to selected crew members. It also bypassed the intended explicit access decision when enabled.

Outcome (2026-11-10): Added a false-by-default `users.crew_bids_access` grant, managed and displayed in Filament Users. Active, verified grantees and existing admins can reach K4 Bids; only admins can manage packages. Removed the crew-bid all-users setting. The existing nav and route use the updated shared access check, and revocation blocks an open workspace without deleting its saved list. Deployment needs the new migration and deliberate grants for intended users; no existing accounts were auto-granted.

Verification: 24 focused tests passed (157 assertions), Pint passed, and one Larastan run passed with zero errors. No full suite or manual browser review was run.

Commit-hook follow-up (2026-11-10): The staged-PHP Larastan check exposed 13 type errors in `CrewBidsTest.php` that the earlier application-only analysis did not cover. Kept the test behavior and fixed Livewire helper inference by splitting assertion chains, used Livewire's public `getData()` for snapshot data, and narrowed date-picker nodes to `DOMElement`. The 25 affected focused tests passed (202 assertions), followed by 2 focused tests (15 assertions) after the final chain fix. Pint and file-scoped Larastan passed; the staged pre-commit check passed after this correction.

Commit message: `feat: grant crew bid access per user`

## [x] Completed: Upgrade bid card depth and header styling

### Goal

Give every shared bid line card more depth, clearer header hierarchy, and consistent 12px spacing.

### Current implementation

Added soft layered shadows, deeper hover shadows, and a 2px hover lift. Cards reserve a 3px left border that turns Aviation Blue when a disclosure is expanded, with a lighter blue accent in dark mode; its fixed width prevents content shifts. Headers use slate-50 in light mode and an opaque slate-800 surface in dark mode. Flying line IDs use bold, darker Slate text. Header, calendar, footer, and warning spacing now use 12px. Hover and state transitions share the disclosure's 240ms cubic-bezier curve, and reduced-motion preferences disable lift and animation.

### Problem addressed

The shared cards needed stronger separation from the background, a differentiated header, more internal space, and a visible expanded state. The view model and existing card/disclosure interactions remain intact.

Verification: Focused Sail tests passed (86 tests, 512 assertions). Pint, one Larastan run with zero errors, the production Vite build, and scoped diff checks passed. Synthetic F83/F55/reserve previews covered a 320px card container in light mode and 1440px desktop in dark mode with an expanded disclosure. Computed styles confirmed 12px padding, the fixed 3px left border, the expanded blue accent, contrasting headers, and no horizontal card overflow. No additional tests were added for this styling-only change. Prior working-tree edits were preserved.

Commit message: `ui: add depth and expanded accents to bid cards`

## [x] Completed: Polish bid card sections and interactions

### Goal

Separate the header, calendar, and footer with consistent spacing and give bid cards clearer hover and expansion feedback.

### Current implementation

Added a subtle header divider, dotted footer divider, 8px section padding, a minimum 80px ID column, and wrapping summary metrics. Cards have a light shadow and stronger border/shadow feedback on hover, with matching dark-theme styling. Card-background clicks toggle the native date disclosure; nested controls, disclosure summaries, prevented clicks, and text selection retain their existing behavior. Existing summary controls provide keyboard access. The view model, typography, colors, and calendar labels remain intact.

Disclosure content uses a 240ms intrinsic-height transition with a cubic-bezier curve and deferred content visibility. Reduced-motion preferences disable animation; browsers without the required CSS support retain native disclosure behavior. Cards now size to their content rather than using the former 150px maximum, accommodating the requested spacing and warnings without clipping.

### Problem addressed

The card sections lacked separation and hover feedback. Background clicks had no expansion behavior, and disclosure content appeared immediately.

Verification: Focused Sail feature tests passed (76 tests, 458 assertions), and all 15 crew-bidding JavaScript tests passed, including background toggling, independent cards, preserved controls, selected text, and prevented clicks. Pint, one Larastan run with zero errors, the production Vite build, and scoped diff checks passed. Synthetic Chrome previews covered a 320px card container, 1440px desktop, both themes, warnings, long credit values, and expanded date content. A real-time Chrome check confirmed intermediate card heights during opening (156 → 496.6 → 508px) and closing (508 → 171.3 → 156px). Physical touch and live authenticated interaction were not exercised. Existing staged work was preserved.

Commit message: `ui: refine bid card sections and disclosure feedback`

## [x] Completed: Extract a bid line view model while preserving the existing appearance

### Goal

Move line presentation decisions out of Blade while retaining the existing bidding layout and styling.

### Current implementation

Added the readonly CrewBidLineViewModel, built after matching and sorting. It prepares summary/detail metrics, flag icons and existing colors, calendar labels and descriptions, trip disclosure labels, credit explanations, warnings, and manual selection rank. The line component renders that contract rather than the original line array. Matching, credit calculations, source data, and bid ordering remain unchanged.

Per the user's follow-up, reverted the visual changes. Retained the original header layout, typography, badge styles, calendar colors, complete date labels at every width, carry-day badge beside the calendar, disclosure spacing, and 150px collapsed-card limit. Trip details and leg timeline templates match their prior versions. The rebuilt stylesheet matches the stylesheet from before the visual changes.

### Problem addressed

The line template chose icons, formatted calendar labels, selected detail metrics, and assembled credit explanations directly from a loosely structured array. These decisions now have a dedicated, testable presentation contract.

Verification: The focused Sail run passed 86 tests (512 assertions), covering missing versus zero values, second-precision credit, 28/29/30/31-day calendars with complete date labels, retained trip/rank data, credit-source explanations, and escaped metadata. Pint, one application-wide Larastan run with zero errors, and the production Vite build passed after reverting the visuals. Scoped diff checks passed. Unrelated CREW_BIDS.md edits were preserved.

Commit message: `refactor: extract bid line view model without visual changes`

## [x] Completed: Set preferences pop out

### Goal

Open K4 Bids preferences in view from any scroll position.

### Current implementation

Replaced the inline preferences section with a viewport overlay using the existing bid-list focus trap and scroll-lock pattern. The panel fills narrow screens and becomes a centered dialog on larger screens. Its form scrolls independently while Close and Done remain visible. Escape and the desktop backdrop dismiss it; reopening from the toolbar retains current preferences. Existing autosave, initial setup, and manual bid order remain intact. Save status, validation/conflict errors, and failed Done requests appear within the dialog; a failed save keeps it open for retry.

### Problem addressed

The sticky preferences control previously opened a section near the page top, requiring users farther down the line list to scroll back up.

Verification: Sail's focused CrewBids feature tests passed (64 tests, 409 assertions), including save/reopen behavior and a conflicting-tab error displayed inside the dialog. All 13 existing crew-bidding JavaScript tests passed. Pint, the production Vite build, and one Larastan run with zero errors passed. Task-scoped diff checks passed. Manual browser, touch, and keyboard review remains outstanding. The user's CREW_BIDS.md edits were preserved.

Commit message: `fix: open crew bid preferences in a responsive dialog`

## [x] Completed: Plan automated bid-package imports

### Goal

Plan monthly imports from forwarded work Outlook email or scheduled crew-bids website downloads.

### Current implementation

Recorded an email-first automation plan in CREW_BIDS.md, with shared receipt/staging/classification, coherent package grouping, deduplication, revision handling, privacy/retention, scheduler recovery, and phased acceptance criteria. Incorporated the user's policy: automatically publish complete validated first packages; hold revisions for review. Existing importer supports three source roles per group rather than the full ten-attachment email. Identified `/Pages/Documents.aspx` in saved portal navigation as a discovery lead, not a verified package source. Recorded the persistent-authentication decision needed before unattended portal downloads.

### Problem addressed

Monthly import currently requires manual file selection, while complete emails include unsupported and potentially personal documents. The plan prevents partial or mixed revisions from replacing packages and preserves private bid lists. No automation, forwarding rule, credentials, infrastructure, or application changes were introduced.

Verification: Inspected importer/parser/publication code, existing tests, scheduler configuration, and local source filenames. Confirmed Laravel 13.34.0 through Sail and checked Boost scheduler/queue documentation plus official forwarding/inbound-mail references. Connected Outlook is a personal account; the actual work-email manifest remains unverified. Documentation diff check passed; no application tests, Pint, or Larastan were needed for this plan.

Commit message: `docs: plan automated bid package ingestion and publication`

## [x] Completed: Review CREW_BIDS.md against the supplied CBA

### Goal

Check the crew-bidding document against the supplied 2021 CKS CBA, especially Part I Sections 5 and 17, and document discrepancies in CREW_BIDS.md.

### Current implementation

Added a dated source review with eight compensation findings and eight scheduling findings, each with clause and printed/PDF page references. Qualified the historical carry-credit formula and examples, corrected the guarantee's verification status, identified the rate arrays as Appendix 5-A's January 1, 2024 longevity-year 1–12 values, and distinguished contractual deadlines from pending live portal discovery. Recorded the agreement's renewal/effective-date provisions and the limits of applying the supplied text to 2026 packages. Application code and portal behavior were not changed.

### Problem addressed

The document called the carry-premium formula confirmed while leaving CBA-defined guarantees, rate provenance, and scheduling constraints unresolved. The review separates direct discrepancies, missing contractual qualifications, and product choices.

Follow-up clarification: Section 5.M establishes transition-credit allocation: all PCH for the transitioning duty is paid in the new bid period, and transition PCH is credited to the compensation Month of the last duty assignment. Added this confirmed rule beside the Carry-In Days definition and January–March compensation boundaries, and explicitly labeled the old departure-only formula as historical implementation. Remaining uncertainty concerns source coverage for applying the rule, additional premium eligibility, and current applicability; the allocation rule itself is defined by the supplied CBA.

User-confirmed application: Recorded one duty period, potentially containing multiple legs, as the Section 5.M duty-assignment boundary. Carry-in credit is the greater of awarded or actually worked credit for each Z day, summed after the daily comparisons; each flight segment's full credit belongs to its departure Z day. Replaced the earlier two-leg illustration with a daily comparison showing why comparing aggregate totals gives the wrong result. Distinguished daily valuation from Section 5.M pay-period allocation and awarded planning values from finalized pay. Attributed the daily greater-of rule to the user's clarification, without inventing a supporting CBA clause. The extra 50% remains conditional on qualifying excess days or scheduled-day-off work, with flight and non-flight treatment kept separate. Preserved the user's documentation-only scope.

Verification: Read both key chapters in full and checked related definitions, rest/deadhead/hostile-area clauses, duration, and implementation LOA through Sail PDF extraction. Compared both stored rate arrays with Appendix 5-A. Documentation-only change; application tests, Pint, and Larastan were not run. Final whitespace/diff review passed.

Commit message: `docs: review crew bidding rules against the 2021 CBA`

## [x] Completed: Seat link before header save status

### Goal

Swap the seat preference link and Saved indicator in the header.

### Current implementation

The First Officer/Captain preference link now precedes the save status, followed by My bid list.

### Problem addressed

The header previously displayed Saved before the seat link. Pint, one Larastan run with zero errors, and diff checks passed. Tests were not needed for this element-order-only change.

Commit message: `ui: place bid seat link before header save status`

## [x] Completed: Addition notice beside header save status

### Goal

Move the added-at-rank notice and Undo addition to the left of Saved in the header.

### Current implementation

The existing notice now appears immediately before the header save status, with its eight-second dismissal, Undo action, loading feedback, and polite status announcement preserved. The header can wrap on narrow screens. Save-recovery actions remain below the header without an empty notice row.

### Problem addressed

Addition feedback previously occupied a separate row below the toolbar. Two focused undo/save-recovery cases passed (10 assertions), along with Pint, one Larastan run with zero errors, and diff checks. No tests were added for this layout-only change.

Commit message: `ui: move bid addition notice beside header save status`

## [x] Completed: Back to lines icon

### Goal

Add an icon to the slide-over's Back to lines button.

### Current implementation

The button pairs the existing label with a decorative left-arrow Heroicon using the established icon sizing and inline spacing. Its immediate close action and focus restoration remain intact.

### Problem addressed

The return action previously had only text. The focused drawer feature test passed (nine assertions), alongside Pint, one Larastan run with zero errors, and diff checks. No tests were added for this visual-only change.

Commit message: `ui: add a back arrow to the bid list close button`

## [x] Completed: Responsive Add and crew bids controls review

### Goal

Improve Add responsiveness and review K4 Bids controls for appropriate JavaScript, debounce, and loading feedback.

### Current implementation

| Controls | Decision and resulting behavior |
| --- | --- |
| Add | Immediate client-side Adding feedback, a reduced-motion-aware spinner, and a guard against duplicate clicks. Selection still waits for server validation. Failures clear the pending state and show the existing request error. Loading disables Add during list mutations and context changes while leaving unrelated filter requests independent. |
| My bid list, Selected, and Back to lines | The drawer stays mounted and opens/closes locally, with reactive expanded state, focus trapping, initial focus, and focus restoration. |
| Manage package, preferences, filters, package info, trip tabs, and disclosures | Keep immediate local JavaScript or native interactions; no debounce or request is needed to open these views. |
| Sort, start airport, layover airport, and Selected only | Send discrete changes immediately on change instead of waiting 250ms. Layover quick filters update their pressed styling immediately while requesting results. |
| Goals, goal ordering, and UTC days off | Preserve immediate client feedback and the shared 250ms preference-save debounce. Done retains its 250ms delay to include pending edits and now shows save progress. |
| Minimum credit and minimum days off | Retain the 400ms typing debounce. Results show delayed loading feedback while filtering. |
| Date-range application, resets, retries, revision review, list moves/removal, and bulk list actions | Keep server validation and persistence, with scoped progress labels and duplicate-action disabling. Empty bulk actions are disabled. |
| Upload, preview, and publication | Show upload/preview/publication progress and prevent overlapping import operations. Keep server-side admin checks. |
| Review and copy | Keep review server-backed and clipboard copying local. Disable copying while requests or preference edits are pending, or when the list is empty. |

Captured Debugbar requests took 2.6–3.9 seconds; one 3.56-second request spent only 26ms on queries and reached its first Blade view after about 3.14 seconds. Code review found repeated decoding of the encrypted package payload for each eligible line. Rendering now decodes each package once and reuses it for line presentation, trips, and revision comparisons. No post-change live timing benchmark was performed.

### Problem addressed

Add previously had no progress label and was disabled by every component request. Several other server controls had no local progress feedback, while opening the drawer required a request. Focused Sail checks passed: 67 bids/filter cases (375 assertions), 13 JavaScript cases including immediate pending state, duplicate suppression, and failure/retry handling, two import cases (14 assertions), and four follow-up cases after the final payload-access correction (29 assertions). Production build, Pint, and diff checks passed. The single Larastan run reported one redundant null-safe expression; it was corrected and the affected paths passed focused tests. Larastan was not rerun under the one-run rule. Browser interaction/focus review remains outstanding. Existing changes and concurrent staging were preserved.

Commit message: `perf: improve crew bid controls and reuse decoded package data`

## [x] Completed: Open Manage package immediately

### Goal

Make the Manage package controls respond immediately.

### Current implementation

Both Manage package buttons toggle the client-side Livewire property directly and announce their expanded state. The admin-only import panel stays rendered with `wire:show` and `x-cloak`, retaining its file input while hidden. Import and publication actions keep their server-side permission checks.

### Problem addressed

Opening and closing the panel previously waited for a server-rendered response. Five focused Sail feature tests passed (32 assertions), covering import/publication, failed imports, access, metadata escaping, and withholding the form from non-admins even when they set the visibility property. Pint, one final Larastan run (zero errors), and diff checks passed. Browser interaction review remains outstanding.

Commit message: `perf: toggle package management without a server round trip`

## [x] Completed: Tool-based user preferences and saved K4 bid seat

### Goal

Move the bid seat selector into user preferences, grouped by tool.

### Current implementation

The Profile form now groups User preferences into Schedule Extractor (airline codes and flight tracker) and K4 Bids (bid seat). The existing profile Save action validates and persists First Officer/Captain for the authenticated user. Omitted seat values preserve the saved choice. K4 Bids loads that seat when opening the workspace and retains it during package changes; each seat keeps its existing private preferences and bid list. The toolbar displays the active seat as a link to the K4 Bids preference section, replacing its selector. Already-open workspaces retain their current seat until reopened.

The migration preserves each existing user's latest workspace seat, with deterministic ordering for tied update times, and defaults users without a workspace to First Officer. The new column and migration record are confirmed in the local database. Existing workspace records are preserved.

### Problem addressed

Seat selection previously lived among workspace controls instead of the user's tool settings. Focused Sail checks passed: 28 profile, migration, and seat-context cases (136 assertions), followed by 68 bids and package-import regression cases (474 assertions). Coverage includes invalid values, omitted preferences, per-user saves, saved-seat precedence over recent workspace history, seat-specific lists and eligibility, package changes, no-package initialization, migration defaults/backfill, and rollback preservation of workspaces. Pint, production build, one final Larastan run (zero errors), and diff checks passed. Browser visual review remains outstanding. Existing toolbar changes and concurrent staging were preserved.

Commit message: `feat: move bid seat into tool-based user preferences`

## [x] Completed: Two-tier crew bids toolbar

### Goal

Separate package/account setup from result navigation, preferences, sorting, and filtering.

### Current implementation

The sticky header now contains two distinct rows. The command bar groups the package selector, publication status, and admin-only Manage package cog in one pill, with Package details beside it and the seat selector and My bid list action on the right. The controls row places Lines/Trips/Reserve on the left, the matching count and preference summary together in the center-left, and sorting and Filters together on the right. Both rows wrap within narrow screens and retain existing theme styles, accessible names, focus treatments, Livewire bindings, and permission checks. The existing resize observer measures the full header for expanded-card action offsets.

### Problem addressed

Package administration and result controls previously competed for space, while the matching count and preferences were grouped with sorting toward the right. Focused Sail checks passed: 64 crew bids feature tests (357 assertions), 11 JavaScript tests, Pint, the production build, and one final Larastan run with zero errors. Diff checks passed. Browser visual review remains outstanding. No new tests were added for this layout-only change.

Commit message: `refactor: split crew bids toolbar into command and control rows`

## [x] Completed: Immediate goal selection and priority ordering

### Goal

Update chosen goals and their priority order immediately while debouncing preference saves.

### Current implementation

The priority list now renders from the client-side goals array. Checkbox changes, Move up, and drag ordering share one 250ms save debounce. Reordering updates that array immediately and uses the bundled Alpine Sort plugin; its DOM order is restored before the keyed loop applies the new order. The client-owned list stays intact during server renders. Native ordered-list markers replace manually repeated rank numbers. Existing server validation, strict ranking, saved goal order, bid-list order, and unsaved-change protection remain in place.

### Problem addressed

The previous goal list waited for a server render after checkbox changes, while Move up called the server immediately. Five focused Sail feature cases passed (42 assertions), covering exact client-order persistence/reload, strict ranking, invalid goals, date selection, and retained bid order. Eleven focused JavaScript tests passed, including immediate moves, drag-order reconciliation, invalid targets, and deferred-save protection. Pint, production build, one final Larastan run (zero errors), and changed-file diff checks passed.

Reviewed the actual Blade goal controls with bundled Alpine and synthetic state/save handling in headless Chrome. Rapid selection, repeated Move up, and checkbox off/on changes updated the DOM with zero immediate saves, then produced one final save after the debounce. A simulated drag callback kept DOM/state order aligned and saved once afterward; no JavaScript errors occurred. This checked client interaction independently of authenticated Livewire requests, which were covered by the focused feature tests; a physical drag gesture was not exercised. Existing source-document edits and concurrent staging/commits were preserved.

Commit message: `perf: update goal priorities instantly with debounced saves`

## [x] Completed: Open crew bid preferences immediately

### Goal

Show or hide the preferences editor immediately when its toolbar button is clicked.

### Current implementation

The toolbar button now toggles the client-side Livewire property directly, with a reactive expanded state. The editor stays rendered and uses `wire:show` to toggle visibility; `x-cloak` prevents an initial flash. Opening/closing no longer waits for a debounce or server response, and hiding the editor retains its inputs and pending selection timers. Preference-save and Done debounces remain in place.

### Problem addressed

The opener previously waited 250ms before requesting a server-rendered editor. Four focused Sail feature tests passed (34 assertions), covering preferences initialization/reload, calendar persistence, priorities, and escaped package metadata. Pint, one final Larastan run (zero errors), and changed-file diff checks passed. No new tests were added for framework visibility internals. Existing working-tree changes were preserved.

Commit message: `fix: open crew bid preferences without a server round trip`

## [x] Completed: Debounce Set preferences and the days-off calendar

### Goal

Reduce repeated preference saves while users choose several goals or UTC days off, with immediate selection feedback.

### Current implementation

Preference open/Done actions now use a 250ms debounce. Goal checkboxes and the days-off calendar each share a 250ms change debounce, sending their complete deferred selection after input settles. Calendar cells retain their layout using native keyboard-accessible checkboxes and immediate checked-state styling. Server-side model updates sort selected dates before saving; existing date validation, saved bid ordering, conflict visibility, clear/range actions, and package-month range defaults are preserved. Pending preference changes participate in the existing leave-page warning before their debounced request begins.

### Problem addressed

Individual day clicks previously sent immediate toggle actions, while each goal checkbox had its own timer. Grouping each selector's updates preserves the final selection when multiple dates are chosen or the same date is toggled repeatedly. Twelve focused Sail feature cases passed (104 assertions), including multi-date persistence/reload, deselection, conflict retention, invalid dates, clearing, and existing range/goal/list behavior. All eight focused JavaScript tests passed, including leave-page protection during the debounce interval. Pint, production build, and changed-file diff checks passed. Browser request timing was not measured. Earlier working-tree changes were preserved.

One final application-wide Larastan run passed with zero errors.

Commit message: `perf: debounce preference actions and batch days-off selection`

## [x] Completed: Start date ranges in the bid-package month

### Goal

Open range date pickers in the selected bid-package month instead of the current calendar month.

### Current implementation

Both From and Through default to the first day of the package month whenever a package/seat context loads. Picker minimum/maximum dates use that month's first/last UTC calendar dates, including leap years. Switching packages resets the range to the new first day. Defaults do not add requested days off or save preferences until the user adds the range; existing server-side date validation remains in place.

### Problem addressed

Empty range fields let the browser initially show the current month, forcing users to navigate to the bid month. Eight focused Sail tests passed (67 assertions), covering first-day defaults with a different current date, year boundaries, February/leap February, rendered picker limits, package switching, explicit range application, existing range/undo behavior, and rejection of out-of-package dates without saving. Pint, one final Larastan run (zero errors), and changed-file diff checks passed. Existing debounce and documentation changes were preserved.

Commit message: `fix: initialize bid date ranges from the package month`

## [x] Completed: Debounce crew bid filter updates

### Goal

Reduce redundant result refreshes during rapid filter and preference changes.

### Current implementation

Added Livewire's 250ms network debounce to sort, required start city, layover airport, goal checkboxes, and Selected only. Native input state still updates immediately. Minimum credit and minimum days off retain their existing 400ms debounce. Package/seat changes, action buttons, date selection, and local panel controls remain immediate.

### Problem addressed

These live controls previously sent a refresh for every change, including intermediate keyboard selections and repeated checkbox changes. Confirmed the installed Livewire 4.4.8 runtime applies explicit network debounce to selects and checkboxes. Four focused Sail feature tests passed (40 assertions), covering strict goals/start-city filtering, sorting, combined layover filters, reset/context changes, and saved order. Pint, one final Larastan run (zero errors), and changed-file diff checks passed. No new tests were added for framework debounce internals; browser request timing was not measured. Existing TODO outcomes were preserved.

Commit message: `perf: debounce crew bid filter and preference updates`

## [x] Completed: Trip leg and layover quick filters

### Goal

Find lines with extended layovers at a chosen airport and exclude short connections without changing the private bid order.

### Current implementation

Added combinable 24h+ and avoid-under-10h controls, a connected-layover airport selector, clear/reset actions, and gold outlines with text on matching timeline segments. Uses existing scheduled UTC connection calculations; source rest remains separate. Positive extended-layover evidence can match partial trip coverage, while avoiding short connections requires all linked trips and consistent connections. Selected lines remain in the bid drawer in their original order. Filters reset with the package/seat context.

### Problem addressed

Previously duration flags required inspecting each expanded pairing individually. The focused Sail regression run passed 11 tests (44 assertions), including exact thresholds, combined filters, absent/empty trips, inconsistent connections, reset/context changes, and preserved source payloads and saved choices.

Commit message: `feat: filter crew bid lines by layover duration and airport`

## [x] Completed: Crew complement and deadhead summary indicators

### Goal

Compare crew distribution and known deadhead legs without opening Details.

### Current implementation

Crew complement now appears below each line ID when present. The existing evidence-based DH indicator keeps its text visible on narrow screens. Route flags, accessible explanations, missing-data omission, and source payloads are preserved.

### Problem addressed

Crew distribution was only available in Details, and narrow screens hid the DH label. Eleven focused Sail cases passed (76 assertions), including collapsed-header content, incomplete trip coverage, unlinked deadheads, duplicate pairings, and missing metrics.

Commit message: `feat: surface crew complement and deadheads in bid summaries`

## [x] Completed: Compact crew bid controls and package metadata

### Goal

Reduce the space above line results while keeping package information, preferences, sorting, and quick filters accessible.

### Current implementation

Moved package details into a native modal opened by the info icon beside the package selector. Saved status now sits in the header; transient notices and save recovery still appear when needed. Lines/Trips/Reserve, match count, a preferences pill, sort, and Filters share one responsive control bar. Filters expands into horizontal layover chips, the airport selector, and existing numeric/selected controls; a gold indicator identifies active filters when collapsed. Preferences still opens the existing editor. Mobile wrapping keeps the bid-list action beside the title and the match count beside the view tabs.

### Problem addressed

Separate status, package metadata, preferences, sorting, and bordered layover rows pushed results down the page. The default view now keeps metadata and filters closed, with keyboard focus, pressed/expanded states, light/dark styling, and existing loading/error feedback.

### Final integration outcome (2026-10-28)

All 55 focused Crew Bids feature cases passed (278 assertions), and all seven focused JavaScript tests passed. After the visual review's final mobile spacing refinement, the two affected rendering/saved-order cases passed again (40 assertions). Pint and the final production build passed. One application-wide Larastan run passed with zero errors; the full test suite was not run.

Reviewed actual Blade markup and production CSS with synthetic, nonpersistent data in headless Chrome at 390px and 1440px, including light/dark appearance, collapsed/expanded filters, card summaries, and the package modal. Neither exact viewport had horizontal overflow. The mobile header/control bar measured 181px/105px, and desktop measured 69px/53px. Trusted Escape input closed the modal and returned focus to its info button without closing Filters; another Escape closed Filters and returned focus to its trigger. Live authenticated interaction and physical touch-device review remain untested. Existing source-document edits, pay-rate data, other working-tree changes, and concurrent staging were preserved.

Commit message: `style: consolidate crew bid controls and collapse secondary metadata`

## [x] Completed: Crew bid pay rates JSON

### Goal

Provide valid JSON pay-rate data for the crew bid tool.

### Current implementation

Converted `app/Data/pay_rates.json` from a JavaScript fragment to a JSON object with quoted `CA` and `FO` keys and numeric arrays. Preserved all 12 rates per seat in their original order.

### Problem addressed

Unquoted keys, `Object.freeze()` calls, and a trailing JavaScript closing wrapper prevented JSON parsing.

Validation: Sail JSON parsing and exact comparison passed for all 24 rates. One Larastan run passed with zero errors. No PHP files changed; Pint was not required. Unrelated working-tree changes preserved.

Commit message: `fix: convert crew bid pay rates to valid JSON`

### Estimated pay specification outcome (2026-10-28)

Updated the Estimated pay section in `CREW_BIDS.md` to reference `app/Data/pay_rates.json` and describe the supplied `CA`/`FO` arrays with 12 numeric rates each. Rate input is now available; rate management, dollar estimates, and pay sorting remain deferred. Currency, effective dates, fleet applicability, longevity mapping, guarantee treatment, and the pay formula still need confirmation.

Validation: Sail JSON parsing confirmed 12 entries per seat. Documentation-only update; checked the focused diff for whitespace errors. No PHP files changed; tests, Pint, and Larastan were not needed. Preserved unrelated working-tree changes.

Commit message: `docs: reference supplied rates in estimated pay specification`

## Completed: FP: Delay reporting: Departure UTC time format

- [x] Format delay reporting UTC timestamps as `2026-10-26 03:47z`.

### Goal

Use `YYYY-MM-DD HH:mmz` for UTC date/time displays in delay reporting.

### Current implementation

Scheduled departure, report timeline and delay endpoints, autosave status, and saved history timestamps now share the requested format. Departure timestamps are converted to UTC before display; missing or unreadable values show `Not recorded`. Stored snapshots and native datetime input values retain their existing formats.

### Problem addressed

Scheduled departure previously displayed raw ISO text such as `2026-10-25T01:00:00+00:00`, while other delay timestamps used inconsistent suffixes and precision.

Validation: Sail focused tests passed (38 tests, 217 assertions), Pint passed, and Larastan passed once with zero errors. Existing unrelated working-tree changes preserved.

Commit message: `fix: standardize delay reporting UTC timestamps`

## [x] Completed: Crew bidding

### Goal

Give eligible crew a private, reviewable workspace for monthly bid packages and ranked choices.

### Current implementation

The initial release imports supported Lines/Trips PDFs and Overview spreadsheets into encrypted shared packages. Crew can browse B747/B777 packages by seat, filter available lines, inspect UTC calendars and trip details, set strict ranking goals, and save a numbered bid list with conflict and revision review. Filament manages draft import/replacement, publication, archive/restore, and deletion under policy and database protections. Source files are not retained after import.

Read-only Kalitta portal discovery validates the observed login and Bid Sheet structure using transient credentials. It does not submit bids; the closed-window report and open-window submission/receipt contract remain unverified. CREW_BIDS.md is the product contract for implemented behavior and pending comparisons.

### Problem addressed

K4 Parser previously lacked a shared package workflow and owner-scoped bid ranking. This branch also established source-aware trip display, missing-data handling, keyboard interaction, responsive controls, and admin lifecycle operations.

Historical validation used focused Sail PHP and JavaScript tests, production asset builds, Pint, and Larastan. Private source samples and manual browser interactions have separate availability and verification limits. Commit history retains the individual implementation and documentation outcomes.

Commit message: feat: add crew bidding imports and private ranked bid workspace

## [x] Completed: Bug: Extracted crew list:
## [x] Completed: FP: Fuel Score: Include TOC, TOD
## [x] Completed: FP: Missing SIGWX and additional fuel notes

### Goal

Extract all five dispatcher notes from `storage/app/private/flight_releases/CKS024201RJGG.pdf`, including the government SIGWX forecast and additional holding fuel for destination thunderstorms.

### Current implementation

`DispatcherNotesExtractor` recognizes both missing headings through the existing bulleted-note parser. It retains source order, joins wrapped bullet text, preserves heading/bullet line breaks, and bounds extraction at the next note, boxed separator, MEL/CDL section, or end of text. Existing ENROUTE SIGWX notes reuse the same parser.

### Problem

The parser's supported heading patterns omitted `GOVT SIGWX PROG FORECASTS AREAS OF` and `ADDITIONAL FUEL ADDED`, silently returning only the runway, maintenance, and FSA notes. The supplied PDF and four synthetic layout regressions reproduced the omission before the fix.

### Validation outcome (2026-10-06)

Through Sail, all 12 `DispatcherNotesExtractorTest` cases passed, including the supplied PDF's exact five-note result and the existing RJAA, PANC, and KCVG release regressions. The focused extraction orchestration and Notes rendering checks also passed: 14 passing tests and 99 assertions total; one separate private-PDF characterization was skipped because `CKS025625KLAX.pdf` is unavailable. Pint passed, and one full application Larastan run passed with zero errors. Boost's version-specific documentation search succeeded. Unrelated working-tree changes and staging were preserved.

Previously saved releases require uploading/extracting the PDF again to populate the two omitted notes. No frontend rebuild is required.

Commit message: `fix: extract government SIGWX and additional fuel dispatcher notes`

## [x] Completed: Capture flight-plan test streams

### Goal

Keep Livewire flight-plan progress frames out of PHPUnit console output while preserving progress assertions.

### Current implementation

The shared flight-plan test case captures output with a callback buffer that absorbs Livewire's explicit flushes and closes in teardown. Extraction tests check captured success and failure progress plus an empty output buffer. Browser streaming remains unchanged.

### Problem

Livewire writes progress frames directly and flushes the buffer, leaking JSON into otherwise passing test output.

### Validation outcome (2026-10-06)

Through Sail, all 41 focused flight-plan Livewire tests passed with 977 assertions and no streamed JSON in console output. The updated extraction test file also passed individually. Pint passed and one full application Larastan run passed with zero errors. Unrelated TODO edits were preserved.

Commit message: `test: capture flight-plan progress streams during Livewire tests`

## [x] Completed: Schedule: R2 status determine

### Goal

Use Duty as the umbrella event type for reserve, training, and deadhead assignments, classify specific duties from assignment context, and replace generic Duty badges with R1, R2, R4, or Training where supported.

### Current implementation

- `DutyEventType` represents FlightDuty, Deadhead, Training, ReserveR1, ReserveR2, ReserveR4, and GeneralDuty. `ScheduleEventType` retains Flight, Duty, Layover, Off, 1in7, and Unknown; legacy deadhead/training values normalize to Duty.
- `DutyTypeResolver` recognizes reserve codes, training keywords, deadhead markers, and flight-duty context. `TripInformationParser` applies it to both tabular and date-range formats, keeps assignment activity codes out of flight-number metadata, and produces `R2 LAX` from the supplied noisy R2 text with LAX station context. Published-roster reserve assignments use the same resolver.
- Duty cards show subtype labels and colors with light/dark variants: amber R1, indigo R2, purple R4, blue Training, slate Deadhead/GeneralDuty, and green FlightDuty. Duty subtype metadata and typed duty DTOs survive serialization and download updates.
- Route-bearing deadheads retain their flight-card route, flight number, airline, timing, and calendar download details. Assignment classification excludes crew-list context; an operating flight remains a flight when a crew member is deadheading. Reserve and training duties remain separate from overlapping flights.
- Extraction and calendar filters include reserve, training, and deadheads under **Duties only**. **Flights only** includes operating flights. Existing legacy deadhead and training payloads still load; saved results missing assignment evidence require re-extraction to obtain newly supported classifications.

### Problem

R2 had only a generic Duty badge, while other reserve/training assignments could be parsed as flights. Activity codes were stored as flight numbers, and deadhead/training classifications were separate event types rather than duty subtypes.

### Validation outcome (2026-10-12)

Through Sail, all 161 focused resolver, parser, DTO, view-model, card-rendering, calendar-export, Livewire schedule, and extraction-logging tests passed with 1,050 assertions. Coverage includes the supplied noisy R2 text, training/reserve assignments in both trip-information formats, legacy payloads, serialization, overlapping duties, and extraction/export filtering. Pint completed successfully; one application-wide Larastan run passed with zero errors. Boost's version-specific documentation search succeeded.

The production Vite build passed after `npm ci --ignore-scripts --no-audit --no-fund` restored the existing lockfile's packages; installed Tailwind 3 had conflicted with the declared Tailwind 4 version. Dependency manifests and lockfiles were unchanged. Badge markup and light/dark classes were verified programmatically; no manual browser review was performed. `duty_extracted_example.json` was unavailable, so its quoted noisy text was covered by a regression fixture in the parser test. Other TODO sections were preserved.

Commit message: `feat: classify schedule duty subtypes and display reserve badges`

## [x] Completed: Repair Pint commit-hook failure

### Outcome (2026-10-12)

Reproduced Pint's broken SHA512 PHAR signature inside Sail and reinstalled only `laravel/pint` v1.30.5 with Composer, bypassing cache, scripts, plugins, and autoloader generation. Dependency manifests, lockfiles, application files, and the Git index were unchanged.

The repaired executable reports Pint 1.30.5. The existing pre-commit hook passed its focused staged-file Pint check and one staged-file Larastan run with zero errors. No application tests were needed for this vendor-only repair. Existing working-tree changes were preserved; no commit was created.

Commit message: `docs: record Pint installation repair and successful hook checks`

## [x] Completed: Schedule: Cleanup Schedule Notes
## [x] Completed: Schedule: Flight radar option
## Completed: Security email
## [x] Completed: Diagnose PDF OCR failures reported after the server migration
## [x] Completed: Include bug email if an error occurs on upload
## [x] Completed: Replace Imagick PDF page rendering with Poppler
## B. Make OCR resolution configurable
## Don't force PSM 6 for every document
## [x] Completed: FP: Envelope: Include flight date in task
## [x] Completed: FP: Delay reporting
## [x] Completed: FP: Prelim flight plans

### Goal

Detect explicitly preliminary flight plans, omit their weight/fuel presentation from Overview, and qualify planning values in dedicated tasks while preserving source values, units, and the document warning. An absent marker does not establish finality or operational approval.

### Current implementation

- Added the focused `ReleaseStatusExtractor`, `ReleaseStatus` enum, and readonly `ReleaseStatusData`. Detection requires the complete supported header warning at a line/asterisk boundary, tolerating case, whitespace/wrapping, and ordinary dash variants, including the supplied PDF's fused asterisk/header layout. The combined native/OCR text is searched; no page provenance is invented. Incidental preliminary prose, partial warnings, filenames, revisions, final-destination headings, and B043/B044 text do not establish preliminary/final status.
- The first matched warning fragment and status pass through parsed/normalized DTOs, builders, serialization, encrypted result storage, and saved-result rebuilding under `flight_plan_data.releaseStatus`. Duplicate headers do not accumulate document text. Missing/malformed metadata and preliminary metadata without a nonempty string warning load as `Unknown` without losing the brief. A completed detection without the supported marker yields `NotMarkedPreliminary`, with no final/green status badge.
- Added a shared `Preliminary flight plan` warning with `Payload estimated — Do not fuel aircraft` and compact section qualifiers for route, FMS, ETOPS, fuel, planned weights, and release context. Unknown results show a neutral message recommending re-upload. Display copy is derived separately; raw matched evidence stays out of Livewire properties, snapshots, and calculator JSON.
- Preliminary Overview omits Ramp Fuel and Weight & Balance alert cards, their values and accessible labels, and fuel/weight navigator indicators in both desktop and mobile markup. Task links remain available. Route and present ETOPS summaries retain preliminary labels. Unknown and unmarked results preserve existing Overview behavior.
- Dedicated tasks retain source values/units, missing-data labels, conflicts, applicability/availability, copying, and structural-limit alerts. Weight comparisons are qualified as preliminary while aircraft structural limits remain reference values. Ambiguous release-value headings now use source wording. Actual FOB inputs remain actual observations.
- Offline Fuel Score receives only derived status/warning display data. Its prepared HTML retains the warning; the page cache is now `pages-v2`, and activation removes obsolete prepared pages. Updated pages require online re-preparation. Existing owner/result-key isolation, calculator arithmetic, draft version, and draft source identity remain unchanged. An already offline browser receives the worker update only after reconnecting.
- Successful replacement uploads replace status and values together; failed replacements retain the previous result/status. Legacy results require re-upload for classification because their source PDF is no longer retained. No dependency, migration, backfill, or additional persistent model was added. The private PDF and crew details were not committed.

### Problem addressed

Previously preliminary planning figures could appear with the same presentation as another parsed release, and no preliminary metadata survived refresh. Explicit document evidence now persists independently of source-value agreement, task availability, ETOPS applicability, and B44 authorization.

### Validation outcome (2026-10-26)

- Elevated Sail access confirmed running application, MySQL, and Redis services. Installed versions included Laravel 13.34.0, Livewire 4.4.8, PHPUnit 12.5.37, and Smalot PDF Parser 2.12.5. Boost documentation transport closed; official Laravel/Livewire testing and Blade documentation were used as fallback. `.ai/rules` is absent.
- Main focused integration run: **199 passed, 2 skipped, 2,214 assertions**. The supplied private preliminary PDF regression passed; the two skips were existing unavailable private fixtures. Coverage includes header variants/negatives, appended and cached OCR text, encrypted extraction/save/reload, raw-evidence privacy, every direct task route, failed/successful replacement, pounds/kilograms, legacy metadata, preserved missing/conflicting values, and exceeded-limit alerts. The full suite was not run.
- Visual review found the remaining sidebar weight count on preliminary Overview. After suppressing fuel/weight navigator indicators, the preliminary feature and navigation tests passed in the follow-up run. The corrected final `OverviewTest` run passed **5 tests, 199 assertions**, checking the full rendered markup and accessible labels rather than visible text alone. Dedicated tasks retain their counters and B44 badge.
- `vendor/bin/sail node --test tests/JavaScript/offline-fuel-worker.test.js tests/JavaScript/offline-fuel-draft.test.js`: **27 passed**, including obsolete-cache removal, reconnect fallback, warning recovery after preparation/restart, and actual-input draft recovery.
- `vendor/bin/sail bin pint --dirty --format agent`: passed after PHP/test changes. One `vendor/bin/sail bin phpstan analyse --memory-limit=1G --no-progress` application run passed with zero errors. `vendor/bin/sail npm run build` passed. Task-scoped staged/unstaged `git diff --check` passed; unrelated concurrent CREW_BIDS.md whitespace was left untouched.
- Reviewed actual Blade components and production CSS in headless Chrome using synthetic, nonpersistent data: light/narrow Overview, dark/desktop Overview, dark/narrow Weight & Balance, and the corrected desktop navigator. Warning text and section qualifiers were readable, cards/indicators were omitted on Overview, and the dedicated exceeded-limit warning/reference limit remained visible. Reviewed widths were 500 and 1,440 pixels. Live authenticated interaction, physical-device offline reload, and actual scanner OCR were not manually exercised; offline/OCR contracts have deterministic automated coverage.
- Initial concurrent feature processes collided on the existing file-backed SQLite test database. Subsequent integration runs used one sequential process with an isolated in-memory database. The malformed disposable test file was preserved under `/tmp`, reset, and restored by `vendor/bin/sail artisan test --compact tests/Feature/FlightPlanResultStoreTest.php --filter=test_it_persists_an_encrypted_result_with_an_opaque_key` (1 passed, 4 assertions); SQLite integrity_check then returned `ok`. The application database was not migrated.

The main integration command was:

```bash
vendor/bin/sail exec -T -e DB_DATABASE=:memory: -e DB_CONNECTION=sqlite laravel.test php artisan test --compact \
  tests/Unit/ReleaseStatusExtractorTest.php \
  tests/Unit/DTOs/ReleaseStatusDataTest.php \
  tests/Unit/ExtractFlightPlanDataTest.php \
  tests/Unit/FlightPlanTextExtractorTest.php \
  tests/Unit/DTOs/FlightPlanDataTest.php \
  tests/Unit/Actions/FlightPlan/BuildFlightPlanDataTest.php \
  tests/Unit/Actions/FlightPlan/BuildFlightPlanPageDataTest.php \
  tests/Unit/FlightPlanResultSerializerTest.php \
  tests/Unit/View/Models/FlightReleasePageViewModelTest.php \
  tests/Feature/PreliminaryFlightPlanTest.php \
  tests/Feature/FlightPlanResultStoreTest.php \
  tests/Feature/Livewire/FlightPlanBrief/Lifecycle/ExtractionTest.php \
  tests/Feature/Livewire/FlightPlanBrief/Lifecycle/SavedResultTest.php \
  tests/Feature/Livewire/FlightPlanBrief/Workspace/OverviewTest.php \
  tests/Feature/Livewire/FlightPlanBrief/Tasks/FmsTest.php \
  tests/Feature/Livewire/FlightPlanBrief/Tasks/EtopsTest.php \
  tests/Feature/Livewire/FlightPlanBrief/Tasks/WeightAndBalanceTest.php \
  tests/Feature/Livewire/FlightPlanBrief/Tasks/EnvelopeTest.php \
  tests/Feature/Livewire/FlightPlanBrief/Tasks/FlightInitTest.php \
  tests/Feature/Livewire/FlightPlanBrief/Tasks/MaintenanceLogTest.php \
  tests/Feature/OfflineFuelScoreTest.php
```

Unrelated working-tree changes and concurrent staging were preserved.

Commit message: `feat: identify preliminary flight plans and label planning data`

## [x] Completed: FP: Remove page labels before field extraction

Goal: Remove printed page headers and footers before extracting any flight-plan fields.

Problem: Page-label removal was local to route, waypoint, maintenance-description, and dispatcher-note handling. The shared PDF text reader and extraction coordinator still passed printed labels into identity, fuel, and other field extractors. Weather also used the printed footer as a section boundary.

Current implementation: Added a shared text normalizer for branded, standalone, repeated, fused, and wrapped page labels. PDF text is normalized after native/OCR assembly and cache retrieval, including the uncached/document-text fallback. The coordinator normalizes direct text input before invoking any field extractor. Route, waypoint, and weather entrypoints use the same normalizer. Labels become form-feed page breaks so weather remains bounded; preliminary-warning and alternate-heading detection recognize those boundaries. Existing operational headers and route identifiers remain content. Existing text-cache entries are cleaned on read without requiring another OCR pass.

Regression coverage checks native/OCR/cached input, missing cache keys, label formats, idempotence, every coordinator dependency receiving cleaned text, and upload/save recovery of identity, fuel, primary waypoints, and bounded weather.

Verification (2026-11-01): The final focused Sail integration run passed 128 tests (780 assertions); one existing unavailable private route fixture was skipped. The supplied RJAA PDF regression passed. An earlier run hit the existing 30-second OCR timeout on page 93; the final run passed without changing OCR limits. Pint passed after formatting the coordinator test, and one Larastan run passed with zero errors. Staged and unstaged whitespace checks passed. No full suite or manual browser review was run.

Commit message: `fix: normalize flight plan page labels before field extraction`

## [x] Completed: FP: Fuel Score: Exclude alternate routing

Goal: Extract and present only departure-to-destination waypoints in Fuel Score. Alternate routes, their waypoints, and their TOC/TOD markers remain unsupported.

Problem: In `CKS024231RJAA.pdf`, page 4/5 footers separate the two primary computed-flight-plan header rows. The parser skipped that header and selected the complete header in the alternate section, presenting the VHHH-to-VMMC alternate as the primary route.

Current implementation: Remove page labels before matching waypoint headers and bound extraction before the alternate section before searching for a table. Missing or incomplete primary headers yield no waypoints instead of falling back to an alternate table. Alternate rows and phase markers are excluded from extracted waypoints, source fragments, saved results produced by new extraction, and Fuel Score calculator data. Existing alternate-airport identification and fuel figures retain their separate meanings.

Added a compact route-table fixture, header and alternate-heading regressions, a saved-calculator rendering regression, and an optional regression using the supplied private PDF. The private PDF and crew details are not included in the changes.

Verification (2026-11-01): All 33 focused waypoint-extractor and offline Fuel Score tests passed through elevated Sail access (251 assertions), including the supplied PDF. The regressions reproduced the alternate-table fallback before the fix. Primary waypoints begin with `35464N`, `ARIES`, and `A4L11`, end with `LIMES` and `VHHH`, and retain destination duration 04:12 and planned FOB 19,800 lb. Alternate waypoints and phase markers stay excluded. Pint passed; Larastan passed once with zero errors; `git diff --check` passed. No full suite or manual browser review was run.

Existing saved briefs and prepared offline calculator pages require re-uploading the PDF and preparing offline recovery again to replace previously extracted alternate waypoints; stored results lack the source section needed for safe automatic repair.

Commit message: `fix: exclude alternate routes from primary fuel score waypoints`

## [x] Completed: Preserve iPad multipart uploads outside the service worker

Goal: Allow flight release uploads from Chrome on iPad while retaining offline fuel calculator recovery and private-cache invalidation.

Problem: Production logs show one selected file followed by a multipart request with no parsed files on iPadOS 26.6 / Chrome 156.0.8078.54, from both On My iPad and company OneDrive. Mac Chrome succeeds against the same FPM settings. The worker reissued every same-origin request through fetch(event.request), matching the multipart body-loss path reported in [WebKit bug 319396, comment 7](https://bugs.webkit.org/show_bug.cgi?id=319396#c7). This is a likely trigger, pending confirmation on the affected iPad.

Current implementation: Multipart requests return from the worker's fetch listener without respondWith or fetch, leaving transmission to the browser. Other requests retain existing behavior, including JSON responses that invalidate cached private data after logout, account changes, release replacement, or clearing results. No PHP, parser, upload limit, dependency, or Vite bundle changes.

Verification: The new upload bypass regression failed before the fix. All 26 focused worker and offline-recovery JavaScript tests passed through Sail after the fix, including multipart headers with boundaries and mixed casing, offline recovery, and JSON mutation invalidation. Git diff whitespace checks passed. Pint and Larastan were not needed for this JavaScript-only change.

Production follow-up: Deploy the updated public/offline-fuel-worker.js through the normal release process. On the iPad, open the fuel calculator online to trigger worker registration/update, allow the update to activate, then reload Flight Plan Brief and select the PDF again. Existing skipWaiting/clients.claim activation is retained. Confirm a successful temporary-upload response with one file and one returned path, followed by completion_received. No production deployment or physical-iPad verification was performed here; if the failure persists with the updated worker active, investigate the broader WebKit file-body issue before changing upload limits.

Commit message: `fix: bypass service worker for multipart uploads`

## [x] Completed: Reject empty Livewire uploads and add safe diagnostics

Outcome: Reproduced Livewire 4.4.8 accepting missing/empty temporary-upload collections and returning empty paths, which its single-file completion handler indexes without checking. Added application middleware requiring a nonempty file list before storage, with a recoverable JSON 422 error keyed for Livewire's upload error handling. The endpoint retains signature validation, CSRF middleware, throttling, individual-file validation, and support for multiple files in other components. Flight Plan Brief rejects malformed single-file completions through the normal upload-error lifecycle while preserving signed-reference validation, saved results, and existing parsing.

Diagnostics: Missing/malformed collections and rejected completions emit bounded warnings. `LIVEWIRE_UPLOAD_DIAGNOSTICS=true` additionally logs upload starts, request status, file/path counts, property presence, numeric PHP upload errors, and effective request-process PHP settings. An `X-Upload-Request-Id` response header identifies request logs. Keyed reference hashes correlate successful temporary uploads with completion calls; repeated hashes for the same component identify repeated completion requests. These records exclude original filenames, PDF data, signed references/URLs, and authentication tokens. Normal lifecycle logging is disabled by default.

Verification: Through Sail, 39 distinct focused endpoint, upload lifecycle, extraction, and saved-result tests passed; one unavailable private fixture was skipped. Coverage includes missing/malformed requests and completions, rejected PDFs, PHP upload errors, signed-reference rejection, multi-file compatibility, successful single uploads, retry and repeated uploads, preserved saved results, and diagnostic privacy/correlation. The existing full-PDF fixture hit a 30-second OCR timeout on page 103 during one run, then passed in isolation without an OCR change. The single Larastan pass reported two related type diagnostics in the file-error logging callback: Laravel's file() annotation assumes a flat file list. Changed inspection to Symfony's file bag so malformed nested multipart entries remain representable, and reran 14 focused request/diagnostic tests including a new nested-entry regression (all passed, 55 assertions). Static analysis was not rerun, honoring the one-pass rule. Pint passed before this final correction; final formatting follows it.

Production follow-up: Deploy through the normal release procedure, rebuild configuration/route caches, and reload PHP-FPM. Temporarily enable diagnostics and refresh configuration to investigate the missing-file trigger. Verify successful PDF upload, invalid-file feedback, retry, and repeated upload in a fresh browser session. Empty requests should return 422 instead of successful empty paths; completion errors should release the loading state. Check the web-request `php_sapi` and limits in diagnostics, and identify whether K4's Nginx server/location uses the observed 20M or 30M limit. The supplied `sudo -u www-data php` check still used CLI. Production's intermittent file-loss trigger and real-browser recovery remain to be confirmed; no deployment or production configuration changes were performed here.

Commit message: `fix: reject empty Livewire uploads and add safe diagnostics`

## Completed: FP: Flight-plan block split across PDF pages

### Goal

Allow `CKS020426RKSI.pdf` to upload and extract its route successfully.

### Current implementation

Page labels are removed from the complete ICAO flight-plan block before matching its fields. Added a portable text regression and an upload test using the private supplied PDF when available.

### Problem addressed

The equipment field ends on page 2 and departure starts on page 3. Intervening page labels caused full flight-plan matching to fail before the existing route-only cleanup could run.

Validation (2026-10-26): The new text test reproduced the reported error before the fix. Focused Sail route tests and the supplied-PDF upload test passed: 33 passed, one unavailable private fixture skipped, 129 assertions. The supplied release completed processing and displayed RKSI/VHHH. Pint passed for changed PHP files; one Larastan run passed with zero errors. No full suite was run.

Commit message: `fix: parse flight-plan blocks split across PDF pages`

## Completed: FP: Delay reporting: Departure UTC time format

- [x] Format delay reporting UTC timestamps as `2026-10-26 03:47z`.

### Goal

Use `YYYY-MM-DD HH:mmz` for UTC date/time displays in delay reporting.

### Current implementation

Scheduled departure, report timeline and delay endpoints, autosave status, and saved history timestamps now share the requested format. Departure timestamps are converted to UTC before display; missing or unreadable values show `Not recorded`. Stored snapshots and native datetime input values retain their existing formats.

### Problem addressed

Scheduled departure previously displayed raw ISO text such as `2026-10-25T01:00:00+00:00`, while other delay timestamps used inconsistent suffixes and precision.

Validation: Sail focused tests passed (38 tests, 217 assertions), Pint passed, and Larastan passed once with zero errors. Existing unrelated working-tree changes preserved.

Commit message: `fix: standardize delay reporting UTC timestamps`

