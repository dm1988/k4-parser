# Pilot flight lifecycle implementation

Develop on `pilot-flight-lifecycle` in three phases. **Plan** makes the schedule persistent. **Fly** connects release and logbook records to that schedule. **Review** uses the confirmed records for reporting and audits, then completes the cutover. Each phase has a release checkpoint and can be enabled for a cohort once its checks pass. [Lifecycle and current storage](FEATURE_BRIDGE.md), [Data model and reconciliation](FEATURES_END_TO_END.md), [UI and UX plan](FEATURES_UI_UX.md), [Current navigation](FEATURES_NAVIGATION.md)

## Phase 1. Plan

Pilots can bring a bid line, verified award, or roster into a persistent schedule, find a flight, and download the schedule.

1. [x] Group the existing tools under **Plan**, **Fly**, and **Review**. Map Bidding and Schedule to their current entry points, Dispatch to Flight Plan Brief, and Reports to saved delay history. Apply current permissions to navigation and direct access.
   - Outcome: Desktop and mobile navigation show only the sections a pilot can use, each opening its default destination, with a secondary row for the current section. Admin Panel moved to the account menu. Search flights appears for the enabled cohort. (Later replaced by direct destinations in the header; see [Pilot navigation](FEATURES_NAVIGATION.md).)
2. [x] Add the owner-scoped leg, trip, activity, import, and observation models. Give each leg a stable public identifier. Reuse the existing bid and roster parsers. Let pilots explicitly accept a line or verified award, or start directly with a roster. Preserve the source baseline and reconcile against the unfiltered roster evidence. Present ambiguous matches for review.
   - Outcome: Pilots add a line from My bid list, save a verified award, or save an extraction. The import review previews new, changed, unchanged, ambiguous, and removable assignments before anything is written. Roster evidence includes events hidden by the extractor's filters. Imports and evidence are owner-scoped, and each leg keeps a ULID and its baseline observation. Ambiguous matches stay pending in Needs review. Removals apply only to assignments the pilot selects, from a selected line, a verified award, or a roster declared complete with no failed files.
3. [x] Put the persistent timeline behind the Schedule destination for the enabled cohort. Generate private ICS downloads through the existing calendar services, with event IDs that survive schedule corrections. Enable **Search flights** for saved schedule records using flight number, departure and destination airports, aircraft registration when recorded, and dates. [Navigation](FEATURES_NAVIGATION.md), [Timeline and calendar design](FEATURES_END_TO_END.md), [Global search](FEATURE_GLOBAL_SEARCH.md)
   - Outcome: Schedule opens a monthly agenda with Needs review, revision notes, and full and per-event `.ics` downloads. Calendar UIDs reuse the award UID when the occurrence is proven, otherwise a record UID. A revision increases SEQUENCE, and a cancellation exports `STATUS:CANCELLED`. Search covers active saved legs by designator variants and carrier aliases, directional airports, normalized tail, and an inclusive UTC date range, with links into the agenda. The feature is controlled by `features.pilot_schedule`. When it is off, Schedule returns to Extract Schedule and saved records are kept.

**Release checkpoint**

- [x] A pilot imports a bid or award, accepts a roster revision, finds the flight in Search, and downloads the updated calendar with the original event UID. A roster-only pilot can complete the workflow independently.
- [x] Reimports and simultaneous submissions produce one intended occurrence. Overnight and month-boundary trips, repeated flight numbers, deadheads, reserve, and all-day assignments retain their meaning. A partial upload leaves unrelated assignments available.
- [x] Existing Crew Bids and Extract Schedule exports still work. Compare the legacy and new schedule outputs for representative cases and verify direct links, permission-aware navigation, and rollback to the previous reader.

**Phase 1 outcome (2026-12-03)**

Delivered on the `pilot-flight-lifecycle` branch, not `feature/pilot-flight-lifecycle`, at the user's request. All checks ran through Sail, one file at a time.

- [x] 42 new tests with 241 assertions passed:
  - The end-to-end workflow covers both acceptance paths: bid line, roster revision across a month boundary, search, then ICS with the original award UID and SEQUENCE 1; and the roster-only path.
  - Reimport replay and a simulated simultaneous submission.
  - A partial upload leaves unrelated assignments and offers no removals. A complete roster cancels only the omissions the pilot approved.
  - An ambiguous match resolves through review, and an apply from a stale preview is rejected.
  - Repeated flight numbers stay separate, deadheads and reserve days keep their meaning, and all-day items show their date.
  - Cross-user access, cohort and feature gates, account deletion, search filters and validation, and navigation by permission.
- [x] 203 existing tests with 1,213 assertions passed. They cover Crew Bids and award exports, Extract Schedule upload and cache isolation, ICS generation, flight-duty calendar export, profile, route authorization, and admin navigation. Two navigation assertions were updated for the new labels.
- [x] Pint passed. Larastan passed with zero errors after fixing 17 findings, including an all-day label that showed a bare `Z` in place of its date.
- [ ] Exercise replay and concurrency on MySQL. Simultaneous submission is covered on SQLite through the unique-constraint path.
- [ ] Check MySQL query plans for the search and timeline indexes.
- [ ] Check the navigation, import review, agenda, and search screens in a browser on desktop and mobile, in light and dark themes, with the keyboard.
- [x] Quick-search suggestions: the header search field lists matches while typing and opens the full results with Advanced search (`34b9052`).
- [x] Links from duty activities to their legs: a leg links to the duty whose report-to-release window contains its departure, recomputed after each import and resolved review, and the agenda links both ways.
- [x] A reference from each roster import to the extract request that read its documents. Bid imports keep their bid package and award report references.
- [x] A roster no longer splits a trip that a bid line or award filed. A saved record stays in a trip that another kind of source filed, and the roster's other legs and activities with the same trip ID join that trip. A different trip ID from the same kind of source still refiles a record that changed.

## Phase 2. Fly

Pilots can reopen the release they saved and confirm what they flew from Dispatch, a manual entry, or a LogTen Pro import. The Phase 1 leg identifier ties together records when the match is established.

1. [x] Add an explicit **Save to timeline** action to Flight Plan Brief. Store distinct owner-scoped release revisions, preserve their dispatch evidence, and link to a leg when identity is known. Hold ambiguous or unmatched releases for review. Keep the current clear and replace behavior for the active brief, and give saved timeline copies their own deletion action. Preserve existing delay reports and link them only when ownership and identity are established.
   - Outcome: **Save to timeline** stores an encrypted copy of the brief as a release revision, identified by a keyed fingerprint. Saving the same release again changes nothing and reports that it is already saved. A release links to a leg only when the flight number, carrier alias, suffix, and direction between equivalent airports match within one service day, and the scheduled departure is within six hours of the ETD. Other releases wait in Needs review or Unmatched. A leg has at most one selected release. A newer release replaces it only when the evidence orders the two: a higher recall number for the same trip, or the not-preliminary copy of a preliminary release. Releases that cannot be ordered stay saved without replacing the selection. **Saved releases** (`/flight-plan-brief/saved`) lets a pilot link, select, unlink, delete, or reopen a release. It also lists delay reports that match the pilot's own flight. Clearing or replacing the active brief does not touch saved releases. A failed save leaves the brief as it was. Access is gated by `save-flight-releases`, which requires both Flight Release and Pilot Schedule access.
2. [x] Add Logbook drafts, confirmations, and amendments. Open the linked draft from Dispatch and allow standalone entries. Capture actual OUT, OFF, ON, and IN where known, and preserve independently reported durations, role, and landing counts. Provide reviewed **LogTen Pro Export Flights (Tab)** imports and a confirmed-entry CSV download.
   - Outcome: **Logbook** lists confirmed entries with filters and keeps flight, simulator, and non-flying totals separate. An entry starts as a draft and can be standalone or opened from a leg. Entries opened from a leg prefill fields from the schedule or the selected release and label where each value came from. These prefilled values are never treated as actual times. Confirming creates an immutable revision. Amending requires a reason and creates a new revision; the previous confirmed revision stays current until the amendment is confirmed. A version check rejects saves from a stale form.
     - **Times and durations.** OUT, OFF, ON, and IN are entered in UTC and roll past midnight. Durations are stored in whole seconds from H:MM or decimal-hour input. A difference between the reported total and OUT-to-IN is shown, and both values are kept.
     - **CSV export.** Exports only current confirmed revisions, escapes formulas, and includes remarks only on request.
     - **LogTen Pro import.** Imports are previewed before anything is written. Every record is classified as new, already imported, changed, possible duplicate, needs review, or invalid. Records with malformed boundaries, duplicate headers, or nonexistent local times block the import or go to review. Applying an import affects only the selected rows. Changes to a confirmed entry become amendment revisions, and the totals before and after are recorded.
     - **Entry points.** The Dispatch brief and the schedule timeline link to **Log flight** or the existing entry.
3. [x] Expand **Search flights** to saved release revisions and confirmed flight entries. Show the details that matched on the schedule, release, or logbook and link to the authorized source. Keep unresolved observations available in their source workflows. [Release and logbook model](FEATURES_END_TO_END.md#storage-and-ownership), [Logbook and LogTen Pro](FEATURE_LOGBOOK.md), [Global search](FEATURE_GLOBAL_SEARCH.md)
   - Outcome: Search covers schedule legs, saved releases, and confirmed logbook entries. All filters must match the same source record. A release or entry linked to a leg appears in that leg's result, which lists every source that matched; unlinked records appear as their own results. A **Source** filter narrows the search to one source. Drafts, other pilots' records, and sources the pilot cannot access are excluded.

**Release checkpoint**

- [x] Repeated uploads, preliminary releases, out-of-order revisions, and changed routes preserve revision history and the chosen release. Clearing or replacing the active brief leaves explicitly saved releases and existing delay reports available. A failed save or link leaves the current workspace usable.
- [x] A pilot can confirm and amend a linked or standalone entry. Reported durations and confirmed actuals survive schedule and release changes. CSV exports reflect the current confirmed revision. Where totals are shown, flight, simulator, and non-flying totals appear separately.
- [x] The LogTen import accounts for every row, deduplicates exact and overlapping imports, and exposes changes to confirmed entries for review. Check the private sample locally and use synthetic fixtures in the repository. Verify that linked search results appear once, identify the matching source, and respect ownership and feature permissions.
  - Status: The synthetic fixtures and search checks pass. The private sample's preview counts are reconciled in the Phase 2 outcome below.

**Phase 2 outcome (2026-12-03)**

Delivered on `pilot-flight-lifecycle`. All checks ran through Sail, one file at a time.

- [x] 51 new tests passed:
  - Saved releases (10):
    - a release links to its leg and survives clearing the brief;
    - saving again returns the existing copy, and the database rejects a duplicate;
    - ambiguous and shifted releases wait in review, and unmatched releases are kept;
    - recall-number ordering;
    - deleting a copy, then reopening it with its delay report;
    - a failed save;
    - another pilot's releases and legs are off limits, and the cohort gate applies.
  - Logbook entries (12):
    - a draft is confirmed with times rolled past midnight;
    - a reported total that differs from OUT to IN is kept, and invalid times and spans are rejected;
    - a leg prefills labelled details and is marked flown;
    - an amendment draft leaves totals and exports on the confirmed revision;
    - a form from a stale tab is rejected, and discarding a draft works;
    - flight and simulator totals stay separate;
    - CSV escaping and the remarks option;
    - another pilot's entries are off limits, and the feature switch and cohort gate apply;
    - account deletion.
  - LogTen import (6):
    - a preview of a BOM, CRLF, and multiline fixture accounts for every record;
    - applying selected records reports the totals;
    - re-uploading reopens the import, and a changed export amends only the selected records;
    - local times convert, and times at daylight-saving edges go to review;
    - a record with the wrong field count blocks the import;
    - unrecognized files are rejected, and imports are private.
  - Search flights (4): grouping linked sources, the source filter, combined filters on one record, and excluded records.
  - Unit tests (19 cases): release ordering, including preliminary status, and duration conversion.
- [x] 318 existing tests passed; one upload test was skipped because its private fixture is not available.
  - The suites cover navigation, the pilot schedule workflow and access, delay history and delay forms, flight plan upload, task routes, result storage, preliminary releases, profile and account deletion, Crew Bids, model conventions, the flight release controller and status, the Flight Plan Brief Livewire tests, and the 9 earlier Search flights tests.
  - One regression was fixed: the save-to-timeline message had been stored in the brief's Livewire snapshot, which a privacy test limits to a fixed set of fields. The message now lasts for one request, and the saved-release status still shows on later visits.
- [x] Pint passed. Larastan passed with zero errors after fixing 19 findings. 16 came from the `casts()` docblock on `LogbookEntryRevision`, which hid the model's casts; it now lists every cast with its type, as the other models do. The other 3 were an unneeded nullsafe access, a redundant `array_filter`, and an input guard. The guard is still in place, because the form receives values from the browser.
- [x] Reconcile the private LogTen sample (1,646 records) against its preview counts.
  - Outcome (2026-12-04). A separate tab-delimited count found 1,646 logical records across 281 columns, including 81 multiline records. The UTC preview in a fresh in-memory logbook accounted for every record. It classified 1,635 as New and 11 as Needs review, with zero in the other outcome groups. Nine review records had no logged or actual time, and two exceeded 20 hours from OUT to IN after date rollover. The 1,635 preselected records comprised 1,606 flights, 22 simulator entries, and seven ground entries. The import summary and review screen agreed, and zero records were applied.
- [ ] Exercise save, link, and import concurrency on MySQL, and check query plans for the release, logbook, and search indexes.
- [ ] Check Saved releases, Logbook, the entry editor, import review, and search in a browser on desktop and mobile, in light and dark themes, with the keyboard.
- [ ] Known limits:
  - Search combines its sources in memory, reading up to 500 records from each.
- [x] Release fingerprints survive an application key rotation. Saving checks the fingerprint under the current key and under each key in `APP_PREVIOUS_KEYS`. A release found under a previous key takes the current fingerprint, so later saves find it after the previous key is retired. Rotate by moving the old key to `APP_PREVIOUS_KEYS` and keeping it there until every pilot's saved releases have been re-keyed by a save or the payloads re-encrypted, because the encrypted payloads also need it. A key dropped without that step lets the same release save a second time.
- [x] LogTen import flags a local time as ambiguous only when it occurs twice because clocks go back. It counts the instants that show that wall-clock time in the chosen zone, using the same check as `FlightTime`. Times that do not exist are still rejected, and times near a change that occur once are no longer held for review.
- [x] The Logbook **Download CSV** control has an **Include remarks** option, off by default, and keeps the kind and tail filters.
- [x] An unmatched release never creates a leg, by design. A release carries no proof that the pilot operated the flight ([Import, matching, and reconciliation](FEATURES_END_TO_END.md#import-matching-and-reconciliation)), and an unmatched release stays available to link later ([Storage and ownership](FEATURES_END_TO_END.md#storage-and-ownership)). Legs come only from schedule sources: a bid line, an award, or a roster. A pilot who flew a flight that is not on the schedule logs it with a manual logbook entry.

## Phase 3. Review

Pilots can review flight history and the evidence behind audit findings. The transition is complete when the new workflows cover the supported legacy use cases and their data can be retained safely.

1. [x] Add period reports from confirmed logbook revisions alongside existing delay history. Separate flight, simulator, and non-flying totals. Add links from reports, audits, and global search back to the authorized source records with the relevant context.
   - Outcome: **Reports** replaces **Delay Reports** in the header. It opens **Flight time** (`/reports/flight-time`) when the logbook is available and delay history otherwise. A tab row switches between the two when a pilot can use both, and the delay history URLs are unchanged. The report covers an inclusive UTC flight-date period: the current month by default, five shortcuts, or a custom range.
     - **Totals.** Each entry counts through its current confirmed revision, so drafts never count and an amendment draft leaves the confirmed revision in the totals. Flight, Simulator, and Non-flying totals stay separate. Non-flying lists Positioning and Ground separately. Each category lists only the durations and counts that were recorded, sums seconds before rounding, and states how many entries have no recorded total. The Logbook totals now use the same query.
     - **Links.** Each counted entry links to its Logbook entry, shows its revision number and any amendment in progress, and links to its Schedule leg when linked. **Download period CSV** reuses the logbook export with the same dates. The Logbook page links to the report. Search already links each match to its schedule leg, saved release, or Logbook entry. Audits do not exist yet, so their links belong to step 2.
2. Deliver the [pilot pay audit](FEATURE_PAY_AUDIT.md) from current confirmed logbook revisions, supporting schedule/award evidence and sourced private non-flight inputs. Generate a [Rainmaker-style daily table and summary groups](PAY_AUDIT_RAINMAKER.md) for manual visual comparison with Rainmaker in another window; do not build clipboard/PDF import, portal access or automatic reported-value differences. Include credits, guarantees, premiums, per diem, banks and gross pay using [versioned rules and acceptance cases](PAY_AUDIT_RULES.md). Reuse verified inputs from the bid pay calculator, while keeping scheduled block, actual block, credit, guarantee and additional/premium money distinct. Show incomplete or unsupported cases with their missing inputs. Biweekly settlement, payslip reconciliation and take-home estimates are later work. Enable any automated night-time or currency results once their rules, inputs, and test cases are established.
   - Status: Checkpoint 1 of [the delivery checkpoints](FEATURE_PAY_AUDIT.md#delivery-checkpoints) is built. **Reports → Pay audit** (`/audits/pay`) generates the audit from current confirmed logbook revisions for a published payroll month or exact UTC dates, with an actuals cutoff. It totals actual OUT–IN block of flights linked to the pilot's schedule or confirmed by the pilot, and lists every other pay category as not calculated. Admins manage payroll months and calendar PDFs under **Pay audit → Payroll calendars** in Filament; each publication is a numbered revision. Saved runs are immutable and name newer data. Checkpoint 2 adds the Rainmaker-style daily table: one row per date with Sched block and Actual block basis columns, the REG/DOFF/1N7/per diem/DYMBG code columns, totals with known-subtotal coverage, expandable activity details, summary groups, a legend and print views. Scheduled legs supply STD/STA and missing-actual evidence. Checkpoint 3 is in progress: flight and air deadhead credits and the contract-Month guarantees (MBPG, the awarded line's Bid Line Guarantee, Monthly Pay) come from cited, versioned rules. Pilots state days off, performed reserve, Training, Computer Based Training, vacation and Personal Days, sick leave, report and release for Duty on a day off, and company-assigned one-in-sevens per UTC Day. These enable Open Time flown on a day off (OTBLK, paid × 1.5 in addition to Monthly Pay), the §5.G reserve minimum (RSRV), training credit (TRNG, 4 PCH a Day under 16 Days in a Month), CBT credit (CBT), vacation credit (VAC, 4 PCH a Day), non-flight Duty on a day off (OTRSRV and OTDUTY: the greatest of 4 PCH, the assignment's PCH or the hours of Duty, above Monthly Guarantee) and one-in-seven credit (1N7). Sick leave earns no daily credit; it conditions MBPG on the sick leave bank and leaves a Hard Line's guarantee open (§7.C.3). Surface deadhead, flying combined with Duty on a day off, and protections are not calculated yet. Checkpoints 4–5 (per diem/banks/gross and exports, cohort release) are not started.
3. Complete the dashboard, navigation, and export cutover after verifying parity. Preserve existing URLs and redirects where callers depend on them. Keep fleet administration in its current access boundary. Retire legacy storage only after every consumer and retention path has migrated and the rollback window has closed. [Reports and Audits](FEATURES_NAVIGATION.md#destinations), [Existing data and rollback](FEATURES_END_TO_END.md#existing-data-and-rollback)

**Release checkpoint**

- Period reports agree with confirmed entries, and delay history and bookmark links remain usable. Every displayed pay adjustment has a rule version, period, input evidence, and calculation basis. Verify examples for over-block and reroute treatment before making those calculations available.
- Account deletion, report access, exports, and search links respect ownership throughout. Compare old and new outputs with the enabled cohort and exercise rollback before retiring compatibility paths.

## Integration at each checkpoint

- Add schema in the phase that uses it. Back up and inventory existing data before migration. Keep user-initiated imports explicit and run any eligible backfill as a dry run first, then in restartable batches with outcome counts.
- Verify focused workflows through Sail. Exercise replay and concurrency on SQLite and MySQL where applicable. Check existing routes and outputs, cross-user access, and newly introduced failure modes. Run Pint when PHP changes and Larastan once at the checkpoint.
- Keep the previous reader available while comparing outputs. If cutover fails, disable the new entry points and preserve accepted data for forward recovery. [Migration and rollback detail](FEATURES_END_TO_END.md#existing-data-and-rollback)

