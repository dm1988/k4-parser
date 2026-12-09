# Pilot flight lifecycle: remaining work

Audited 2026-12-07 against every document in this folder, the root [TODO.md](../TODO.md), and the code on `pilot-flight-lifecycle` at `fec8959`. Each item links to the document that requires it. Items marked *(verified open)* were checked in the code during the audit.

This list collects remaining work in one place. Record how each item was finished (behavior, checks, commit) where the existing convention puts it: the phase outcomes in [FEATURES_IMPLEMENTATION.md](FEATURES_IMPLEMENTATION.md) and the task entries in the root [TODO.md](../TODO.md). Then tick the item here. [FEATURE_PAY_AUDIT.md](FEATURE_PAY_AUDIT.md#delivery-checkpoints) asks for no competing backlog, so pay audit details stay in the root TODO and only the open items are listed here.

## 1. Verification debt (blocks a cohort release)

Every phase checkpoint left these open. They apply to all of the work below.

- [ ] **MySQL concurrency.** Exercise schedule import replay and simultaneous submission, release save and link, LogTen apply, and pay audit run and statement saves on MySQL. So far all of these were tested on SQLite only. [Phase 1](FEATURES_IMPLEMENTATION.md#phase-1-plan), [Phase 2](FEATURES_IMPLEMENTATION.md#phase-2-fly), [Pay audit records](FEATURE_PAY_AUDIT.md#records-and-reproducibility)
- [ ] **Query plans.** Check SQLite and MySQL plans with representative history for the timeline, search, release, logbook, and pay audit indexes before adding owner-first indexes. [Laravel implementation](FEATURES_END_TO_END.md#laravel-implementation), [Search rollout](FEATURE_GLOBAL_SEARCH.md#laravel-implementation-and-rollout)
- [ ] **Browser review.** Check each screen on desktop and a narrow mobile viewport, in Light, Dark, and System modes, with the keyboard only (focus, Escape, focus return):
  - navigation, schedule import review, agenda, and calendar downloads
  - Saved releases, Logbook, the entry editor, and LogTen import review
  - the header search field (the `lg` breakpoint is tight with five destinations) and the results page with Advanced search
  - Flight Plan Brief **Upload new release** (root TODO: browser check still open)
  - the pay audit table, including print and print with all details

  [UI acceptance](FEATURES_UI_UX.md#interaction-and-acceptance)
- [ ] **Flight plan OCR test.** `FlightPlanUploadTest::test_the_supplied_release_with_a_page_break_in_the_flight_plan_finishes_processing` fails with "An image-only page in the uploaded PDF could not be read by OCR." It fails on `a4a0e80` without later changes, so the cause predates the lifecycle follow-ups. The test runs real OCR on the private fixture `storage/app/private/flight_releases/CKS020426RKSI.pdf` and skips where that file is absent. Check the container's OCR setup before changing the test. In the same file, `test_page_labels_are_removed_before_extracting_and_saving_flight_plan_fields` failed once in a long run because `livewire-tmp` was missing, then passed alone. *(verified open)*
- [ ] **Feature flags.** Add `FEATURES_PILOT_SCHEDULE_*`, `FEATURES_PILOT_LOGBOOK_ENABLED`, and `FEATURES_PAY_AUDIT_*` to `.env.example`. They exist in `config/features.php` but not in the example file. *(verified open)*
- [ ] **Production data.** Back up and inventory each deployed schema, then run the lifecycle and pay audit migrations. The production migration has not been run. [Existing data and rollback](FEATURES_END_TO_END.md#existing-data-and-rollback)

## 2. Plan (Phase 1) follow-ups

- [x] Link duty activities to their legs. A leg links to the owner's flight or general duty whose report-to-release window contains its departure. Cancelled records, other trips, and ambiguous matches stay unlinked. Links are recomputed after each import and resolved review. The agenda links each duty to its flights and each flight to its duty. Legs saved before this change link on their next import. [Storage and ownership](FEATURES_END_TO_END.md#storage-and-ownership), [Phase 1 outcome](FEATURES_IMPLEMENTATION.md#phase-1-plan)
- [x] Record a reference from each schedule import to its extract request. A roster import saves the extraction run that read its documents. The run's ID travels with the owner-bound cached evidence, so it never comes from the browser. Deleting the run clears the reference and keeps the import. Imports saved before this change, and previews cached before it, have no reference. [Storage and ownership](FEATURES_END_TO_END.md#storage-and-ownership)
- [x] Fix partial roster uploads that file one trip under more than one trip reference. A published roster prints the trip ID only on the trip's first row, so a roster moved that leg into a new `roster:` trip and left the rest under the award's `bids:` trip. Now a saved record stays in a trip that another kind of source filed, and the roster's other records with that trip ID join it. [Phase 1 outcome](FEATURES_IMPLEMENTATION.md#phase-1-plan)
- [x] Make schedule records correctable ([UX improvements 1](UX_IMPROVEMENTS_1.md)). Each agenda row can be corrected (flight, route, UTC times, tail, participation; date, times, and station for activities), removed, or restored. A correction keeps the imported observation as it was and records each field's imported value; the agenda shows both, and an append-only `schedule_corrections` history records every change with an optional reason. A removal sets the new `removed` status rather than deleting: the logbook entry, audit inputs, and calendar UID are kept, and the calendar exports it as cancelled. On reimport, a match to a removed record, or one that disagrees with a corrected field, waits for review. A complete roster never offers a removed record for cancellation, and an import the pilot applies over a correction is recorded in the history. Mutations check the schedule gate, ownership (another pilot's reference is not found), and the revision the pilot reviewed. Tests: `ScheduleCorrectionTest`. The 164 schedule, logbook, search, and pay audit tests pass on SQLite. Browser review not done (see section 1).
- [x] Make assignment status and actions understandable ([UX improvements 1](UX_IMPROVEMENTS_1.md)). A flight's status joins its assignment and logbook state ("Scheduled · Not logged", "Scheduled · Draft entry", "Scheduled · Upcoming", "Flown · Confirmed entry", "Proposed bid assignment", "Cancelled · Confirmed entry" with an explanatory note); Flown comes only from a confirmed entry, and the separate Flown badge is gone. Each flight offers one logbook action: View logbook entry, Continue entry or amendment, Log flight, Log positioning for deadheads, or **Record as flown…** for an ended proposed or cancelled flight. That opens the editor with a required "I flew this flight" confirmation, and the confirmed revision keeps the schedule status as source evidence. Upcoming flights, ground transfers, and removed flights offer no logging. Deadhead entries open as Positioning, with operating-only fields hidden while empty. Past reserve, day-off, and training days link to the pay audit for that date. The Schedule month lists **Flights needing logbook entries**: scheduled operating and deadhead flights that have ended without a confirmed entry (`FlightsNeedingLogbookEntries`, reusable for audit preparation). Tests: `ScheduleAssignmentStatusTest`; 169 related tests pass on SQLite. Browser review not done.
- [x] Improve the schedule-to-logbook handoff ([UX improvements 1](UX_IMPROVEMENTS_1.md)). The entry editor opens with a **What this entry needs** panel: entry type and UTC flight date to confirm; for the pay audit, OUT and IN (live, with the actual block once entered) and a schedule link or audit confirmation; everything else optional. Fields are marked "required" or "for pay". Entered times are listed as full UTC instants with "(next day)" for overnight arrivals, with calculated block (OUT to IN) and air (OFF to ON). Prefilled identity and blank actual times are unchanged; planned times are never copied. Pay audit logbook links carry the audit's period and cutoff (`audit[...]`, rebuilt from `selectionQueryFor`); the editor keeps them through saves and shows **Return to audit preparation**, built only from the fixed audit route with validated values. A page accepts one successful save or confirmation, so repeated clicks or queued retries cannot record an entry twice. Tests: `LogbookHandoffTest`; 191 related tests pass on SQLite. The audit links only to existing entries; links to create missing entries belong to audit preparation (item 5). Browser review not done.
- [x] Reconcile imports with existing flight records ([UX improvements 1](UX_IMPROVEMENTS_1.md)). `FlightRecordMatcher` compares two records field by field with the existing `AirportAliases` and `CarrierAliases`, now including the pilot's profile airline codes (or the configured K4/CKS). A likely match needs the same UTC day (or overlapping actual times), an equivalent route or aircraft, and no contradiction; different flight numbers, suffixes, routes, or schedule legs, and non-overlapping actual times, mean separate flights. A flight number alone never matches. A suffix on one side only, a leading-zero difference, or airport codes the cache cannot resolve stay "not verified" and need overlapping actual times. The keyless same-date, same-total rule is kept. LogTen Pro previews use it in place of the exact-text signature, look up IATA/ICAO pairs the cache lacks (preview only), and list each candidate entry with provenance, evidence, and differences; the pilot can match the record to the entry unchanged, amend the entry with the imported values as a new revision (refused while an amendment is in progress), or add a separate entry. A new record that belongs to exactly one unlogged schedule leg shows it and links it on apply unless the pilot clears it. The logbook lists unresolved likely duplicates above the totals: **Separate flights** stops flagging the pair; **Same flight · keep A/B** sets `duplicate_of_entry_id` on the other entry, which keeps its revisions but is left out of totals, the period report, CSV export, and the pay audit until restored from the entry. A schedule link moves to the kept entry only when it has none, and moves back on restore. Decisions are append-only in `logbook_duplicate_reviews` with the revisions reviewed; stale revisions, entries on different legs, and other pilots' entries are refused. The period report and pay audit show a notice while their dates have unresolved duplicates. The entry editor marks the likely schedule leg. Tests: `LogbookReconciliationTest`; 107 logbook, schedule, and search tests and 84 pay audit and release tests pass on SQLite. Not done: the Schedule's "Flights needing logbook entries" does not yet suggest an unlinked matching entry; airport equivalence on the logbook page is cache-only; browser review not done.
- [x] Add a resumable audit-preparation flow ([UX improvements 1](UX_IMPROVEMENTS_1.md)). After dates and a cutoff are chosen, /audits/pay shows **Audit preparation** first: A profile and bid context (fleet, position, each contract Month's bid award and line type), B schedule coverage (days no imported schedule covers, never read as days off; payroll month versus whole contract Months), C flight actuals (ended flights without an entry, drafts, confirmed flights not on the schedule, missing actual block, possible duplicates; flights after the cutoff are named but not counted as missing), D non-flight facts (day-off, reserve and training statements for dates where saved evidence makes them matter, deadhead carrier and timing, and vacation, sick, CBT, one-in-seven and Duty on a day off only if they apply), and E supported results (calculated, conditional, waiting on inputs, not calculated). Each task shows what is missing, why it matters, the affected dates or records, and a direct action, with the statuses Needs input, Needs review, Complete, Not applicable, Unsupported and If it applies. `PayAuditPreparation` recomputes every status from saved records; the last selection is kept in the session, so the page resumes after a reload or from the Reports tab. The existing confirmation, carrier and day-statement forms moved into their tasks; the daily table, summary and rules open on request (`details=1`), always labelled a partial preview, and finishing every task still says the audit is not a complete gross-pay audit. Schedule links its month (the published payroll month when there is one) and Logbook links to preparation. No new mutations. Tests: `PayAuditPreparationTest`; 174 pay audit, logbook, and schedule tests pass on SQLite. Not done: browser review (desktop/mobile, light/dark, keyboard); the stale "What is not calculated" panel is left for item 7.
- [x] Reduce repeated entry without inventing facts ([UX improvements 1](UX_IMPROVEMENTS_1.md)). Audit preparation reuses saved evidence as context and suggestions only. Each date in the day-off, reserve and training tasks shows why it is listed: the credited flights, deadheads and planned reserve or training on that Day, with the schedule's title (for example "Planned R2"); nothing is pre-selected. A confirmed flight not linked to the schedule that matches exactly one unlogged scheduled leg (the logbook import matcher; a leg two entries point to is left out) is listed with **Review link**, and that leg offers **Review suggested entry** instead of **Log flight**; both open the entry editor, which already marks the leg, so the audit still never writes the logbook. Day-off, reserve and training tasks with two or more open Days, and deadhead carriers with two or more open, offer **Record several … at once**; vacation or Personal Days, sick leave, CBT and one-in-sevens offer every Day up to the cutoff. The pilot selects the items, one answer and one source (optional note), then reviews each item's current answer and change before saving. `RecordPayAuditBatch` writes through the single-item actions, all or none, skips items that already have the answer, keeps earlier answers in their history, and refuses the batch when any item changed after the preview. Duty on a day off stays per Day because each needs its own times. Options are fixed server-side; another pilot's leg, a Day that has not started, and more than 62 items are refused. Tests: `PayAuditBulkEntryTest`; 185 pay audit, logbook, and schedule tests pass on SQLite. Not done: browser review; carrier category is never suggested, and day-off status has no suggestion source until awarded-line OFF days are enabled as evidence (`PAY_AUDIT_RULES.md`).
- [x] Make audit results accurate and readable ([UX improvements 1](UX_IMPROVEMENTS_1.md)). The stale amber "What is not calculated" panel is replaced by **What these results show**, built from the calculation state by `PayAuditReportViewModel::resultStatus()`. It has four groups: missing information you can supply (needs evidence), conditional results (a value that depends on a stated condition, with the open Days), calculated results, and not calculated by this version (unsupported coverage, unsupported columns, Credit Hours Due and gross). Known zero, unknown and not applicable are listed separately under calculated results. A total with open Days shows its known subtotal as **Known part only**, and a zero with open Days reads "(so far)". The gross box says no value on the page is a payable total. **How each pay category is handled** derives each category's status (calculated, calculated with assumptions, waiting on your inputs, not calculated, partial view) from its columns' states. Audit preparation step E uses the same component, and `PayAuditPreparation::results()` is removed. The bid context shows each Month's awarded line and type, or why it is not known, instead of "Not recorded yet". Calculation versions and the rule set moved into a closed **Technical details**; the daily table and **Pay rules, formulas and contract references** stay expandable. Internal labels ("checkpoint N", "gross bridge") are rewritten at display time by `PayAuditText::plain`, so saved runs read the same, and the source strings now say "Not calculated yet". No calculation changed. Tests: `PayAuditResultsTest`; 190 pay audit, logbook, and schedule tests pass on SQLite. Not done: browser review (desktop/mobile, light/dark, keyboard).
- [ ] Count a changed trip ID as a change. A roster that moves an otherwise identical leg to another trip of its own kind reports it unchanged and leaves it in the old trip, and the writer still creates the new trip with nothing in it. *(verified open)* [Phase 1 outcome](FEATURES_IMPLEMENTATION.md#phase-1-plan)
- [ ] Carry a published roster's trip ID to the rest of the trip. Only the row that prints it carries it today, so the trip's later legs and duties have no trip unless a bid line or award filed them. [Storage and ownership](FEATURES_END_TO_END.md#storage-and-ownership)

## 3. Fly (Phase 2) follow-ups

- [x] Add a control for the logbook CSV **remarks** option. **Download CSV** now has an **Include remarks** checkbox, off by default, that keeps the kind and tail filters. [Phase 2 known limits](FEATURES_IMPLEMENTATION.md#phase-2-fly)
- [x] Let an unmatched release create a leg of its own, or document why it never should. Documented: a release carries no proof that the pilot operated the flight, so legs come only from schedule sources. [Phase 2 known limits](FEATURES_IMPLEMENTATION.md#phase-2-fly)
- [x] Decide how release fingerprints survive an `APP_KEY` rotation. Saving also checks fingerprints under `APP_PREVIOUS_KEYS` and re-keys a match. [Phase 2 known limits](FEATURES_IMPLEMENTATION.md#phase-2-fly)
- [x] Replace the ambiguous-DST heuristic in LogTen import with a deterministic check. A time is ambiguous only when it occurs twice in the chosen zone. [Phase 2 known limits](FEATURES_IMPLEMENTATION.md#phase-2-fly)
- [ ] Optional: one shared upload button that identifies the document from its PDF content and asks when uncertain. (Root TODO, "Unified upload".)

## 4. Global search

The header field, quick suggestions, and Advanced search shipped in `34b9052`.

- [ ] Link matching saved delay reports, and later audit findings, from a result. Apply their permissions independently of the flight group. *(verified open)* [Searchable records](FEATURE_GLOBAL_SEARCH.md#searchable-records-and-results), [Rollout step 4](FEATURE_GLOBAL_SEARCH.md#laravel-implementation-and-rollout)
- [ ] Add the date basis choice: default **Recorded flight date**, plus **UTC departure date** for known instants. Derive a service date from a known station time zone, or label a UTC fallback. Today every source filters on its own UTC date column. *(verified open)* [Date filter](FEATURE_GLOBAL_SEARCH.md#search-experience)
- [ ] Move grouping and paging into the database before history grows. Search reads up to 500 records per source and groups them in memory. [Phase 2 known limits](FEATURES_IMPLEMENTATION.md#phase-2-fly)
- [ ] Decide whether the header field should accept unhyphenated all-letter registrations (such as `CGXYZ`). Today a tail must contain a digit or a hyphenated prefix, so plain words are not read as tails. The Advanced tail filter accepts any form.
- [ ] Acceptance tests still owed: overnight flights at UTC date boundaries, and a confirmed LogTen entry with a date and no departure instant. [Acceptance](FEATURE_GLOBAL_SEARCH.md#acceptance)

## 5. Review: pay audit

Checkpoints 1 and 2 are complete, and checkpoint 3 is the current focus in the root TODO. Contract and rule references are in [PAY_AUDIT_RULES.md](PAY_AUDIT_RULES.md#rule-inventory).

### Checkpoint 3: rules not yet calculated

- [ ] Read each flight's duty through its leg's duty link in the confirmed-flight adapter and schedule evidence, record the duty in saved runs, and name changed links on reopening. Owner decision, 2026-12-07. [Duty links](PAY_AUDIT_RULES.md#duty-links)

- [ ] Surface deadhead (§5.H.2).
- [ ] Taxi and repositioning (§5.K), maintenance and drug/alcohol test pay (§5.O, §5.R), and Check Airman and instructor overrides (§5.Q).
- [ ] Flying or R-4 combined with non-flight duty on a day off (§5.L.1 with §5.L.2).
- [ ] Transition attribution (§5.M), carry protection, and excess days (§17.D.7, §17.K).
- [ ] Late travel home (§17.A.1, §17.A.6) and hostile area (§5.D.4–5). Both need a complete primary review first.
- [ ] Guarantee adjustments: unavailability proration (§5.C.1), Composite and CQ Training Lines, ADJBPG removals, and line type (still shown as not recorded).
- [ ] Sick leave bank debits and the §7.C.3 administrative charge. Vacation bank, pay in lieu of vacation (§8.K), and the §8.B availability condition.
- [ ] Verify the OTPREM, TDOTPREM, TL200OT, CDHRS, ABVMBG, and ABVGUAR mappings, and the unverified codes INSTR, COVTST, DRGTST, PPOTBLK, PPOTPRM, 200OT, and 6.0. [Credit column registry](PAY_AUDIT_RAINMAKER.md#credit-column-registry)
- [ ] Use an awarded `OFF` from the Lines PDF as the initial day-off baseline. **Blocked:** which package revision governs an award is unknown (`CREW_BIDS.md` S9). [SDFDO findings §1–2](K4_SDFDO_Contract_and_Bid_Process_Findings.md#1-which-package-revision-governs)

### Checkpoint 2 leftovers

- [ ] Local time display, a selected-day detail view on mobile, and print continuation labels. (Root TODO, checkpoint 2 limitations.)

### Checkpoint 4: per diem, banks, gross pay, and exports (not started)

- [ ] Per diem from a complete travel and duty timeline after a full §6 review. Track mileage separately. [Per diem and banks](PAY_AUDIT_RULES.md#per-diem-and-banks)
- [ ] Bank ledgers: opening, accrual, usage, adjustment, and closing, with reference dates and unallocated changes shown.
- [ ] Gross bridge with dated rate intervals, exact rational cents, and a declared rounding policy. [Component graph](PAY_AUDIT_RULES.md#build-a-component-graph)
- [ ] Authenticated CSV, JSON, and print exports from the same view model, with formula escaping. None exist today. *(verified open)*
- [ ] Per diem payment timing from the payroll calendar ("last pay check in the following month"). December 2026 needs the full January 2027 calendar. [Supplied 2026 payroll calendar](PAY_AUDIT_RULES.md#supplied-2026-payroll-calendar)
- [ ] Operations: upload and publish the 2026 Payroll Calendar PDF in Filament. The months are seeded; the PDF is not published. (Root TODO, checkpoint 1.)

### Checkpoint 5: cohort release (not started)

- [ ] Focused regression run, plus desktop, mobile, keyboard, light/dark, and print review.
- [ ] A private, owner-authorized comparison against a live Rainmaker report. Public fixtures stay synthetic.
- [ ] Enable `FEATURES_PAY_AUDIT_FOR_ALL_USERS` for the cohort. [Delivery checkpoints](FEATURE_PAY_AUDIT.md#delivery-checkpoints)

### Contract questions needing an owner or union interpretation

- [ ] How carry-in, new-line `OFF`, §17.K adjustments, and §5.L valuation interact. [SDFDO findings §3](K4_SDFDO_Contract_and_Bid_Process_Findings.md#3-carry-in-overlapping-new-line-off-extra-calendar-days)
- [ ] Training on a day off: §5.L.2 and §5.N.5 are currently paid once, provisionally. Confirm. [SDFDO findings §4](K4_SDFDO_Contract_and_Bid_Process_Findings.md#training-on-sdfdo)
- [ ] Which Monthly Guarantee §5.N.3 means for 16 or more training days, and whether recorded training days can stand in for scheduled ones (§5.N.2).
- [ ] Whether a Lines package marks company-assigned one-in-sevens, given the tension between §2 and §17.D.8. [SDFDO findings §5](K4_SDFDO_Contract_and_Bid_Process_Findings.md#5-can-the-package-establish-company-assigned-one-in-sevens)
- [ ] Whether a vacation Day on a day off is paid (§8.C.2).
- [ ] The CBT §5.N.4.a reading "above MBPG = in addition to Monthly Pay".

## 6. Review: Phase 3 cutover (not started)

- [ ] Compare legacy and new outputs with the enabled cohort: Extract Schedule exports, award calendars, the brief, and delay history. [Phase 3 step 3](FEATURES_IMPLEMENTATION.md#phase-3-review)
- [ ] Cut the dashboard, navigation, and exports over to the new workflows. `/dashboard` still opens the extractor. Keep existing URLs and add redirects where callers depend on them.
- [ ] Build the restartable Artisan backfill: dry run first, bounded chunks by stable ID, production idempotency keys, and outcome counts without private data. No such command exists yet. *(verified open)* [Existing data and rollback](FEATURES_END_TO_END.md#existing-data-and-rollback)
- [ ] Phase 3 release checkpoint:
  - verify over-block and reroute examples before enabling those calculations
  - review ownership across account deletion, report access, exports, and search links
  - exercise rollback
- [ ] After the rollback window closes, retire legacy storage only once every consumer and retention path has migrated. Inventory `flight_events` producers and consumers separately.

## 7. Deferred by design (not in the first release)

Listed so they are not mistaken for gaps.

- Subscribed calendar feed with a revocable credential. [Calendar and retention](FEATURES_END_TO_END.md#calendar-and-retention)
- An outbound logbook format for another product (validate it in the receiving product first). [Pilot workflow](FEATURE_LOGBOOK.md#pilot-workflow)
- Biweekly allocation, settlement, payslip reconciliation, tax, deductions, and take-home estimates. [Later paycheck boundary](PAY_AUDIT_RULES.md#later-paycheck-boundary)
- Automated night-time and currency results, once their rules and test cases exist. [Phase 3 step 2](FEATURES_IMPLEMENTATION.md#phase-3-review)
- Rainmaker ingestion, automated differences, and portal access are excluded by owner decision, not deferred. [Confirmed scope](FEATURE_PAY_AUDIT.md#confirmed-scope)

## 8. Documentation corrections

Statements in this folder that no longer matched the code, corrected 2026-12-07:

- [x] `FEATURE_BRIDGE.md`, `FEATURE_LOGBOOK.md`, `FEATURES_END_TO_END.md`, and the opening of `FEATURES_IMPLEMENTATION.md` name the branch `feature/pilot-flight-lifecycle`. The work is on `pilot-flight-lifecycle`.
- [x] `FEATURE_BRIDGE.md` "What the app stores today" describes storage before the lifecycle work. Mark it as the historical baseline or update it.
- [x] `FEATURE_LOGBOOK.md` and `FEATURES_END_TO_END.md` call the leg, release, and logbook models "proposed". They are implemented.
- [x] `FEATURE_PAY_AUDIT.md` says "Status: specification, not implemented" and "Delivery of this change: Documentation only". `PAY_AUDIT_RULES.md` says "Do not write implementation tests for this documentation-only change". Checkpoints 1–3 are built.
- [x] `FEATURES_UI_UX.md` lists **Delay Reports** in the header (now **Reports**). Its Search section describes a filter toolbar on desktop and a disclosure only on mobile; the page now uses one Advanced search panel at every width, with a header field.
- [x] `FEATURES_IMPLEMENTATION.md` Phase 1:
  - step 1's outcome describes a secondary section row, which was replaced by direct destinations
  - "Not built yet" lists quick-search suggestions, which shipped in `34b9052`
- [x] `FEATURES_NAVIGATION.md` should say Search is a field in the header rather than a link.
