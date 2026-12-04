# Pilot flight lifecycle implementation

Develop on `feature/pilot-flight-lifecycle` in three phases. **Plan** makes the schedule persistent. **Fly** connects release and logbook records to that schedule. **Review** uses the confirmed records for reporting and audits, then completes the cutover. Each phase has a release checkpoint and can be enabled for a cohort once its checks pass. [Lifecycle and current storage](FEATURE_BRIDGE.md), [Data model and reconciliation](FEATURES_END_TO_END.md), [UI and UX plan](FEATURES_UI_UX.md)

## Phase 1. Plan

Pilots can bring a bid line, verified award, or roster into a persistent schedule, find a flight, and download the schedule.

1. Group the existing tools under **Plan**, **Fly**, and **Review**. Map Bidding and Schedule to their current entry points, Dispatch to Flight Plan Brief, and Reports to saved delay history. Apply current permissions to navigation and direct access.
2. Add the owner-scoped leg, trip, activity, import, and observation models. Give each leg a stable public identifier. Reuse the existing bid and roster parsers. Let pilots explicitly accept a line or verified award, or start directly with a roster. Preserve the source baseline and reconcile against the unfiltered roster evidence. Present ambiguous matches for review.
3. Put the persistent timeline behind the Schedule destination for the enabled cohort. Generate private ICS downloads through the existing calendar services, with event IDs that survive schedule corrections. Enable **Search flights** for saved schedule records using flight number, departure and destination airports, aircraft registration when recorded, and dates. [Navigation](FEATURES_NAVIGATION.md), [Timeline and calendar design](FEATURES_END_TO_END.md), [Global search](FEATURE_GLOBAL_SEARCH.md)

**Release checkpoint**

- A pilot imports a bid or award, accepts a roster revision, finds the flight in Search, and downloads the updated calendar with the original event UID. A roster-only pilot can complete the workflow independently.
- Reimports and simultaneous submissions produce one intended occurrence. Overnight and month-boundary trips, repeated flight numbers, deadheads, reserve, and all-day assignments retain their meaning. A partial upload leaves unrelated assignments available.
- Existing Crew Bids and Extract Schedule exports still work. Compare the legacy and new schedule outputs for representative cases and verify direct links, permission-aware navigation, and rollback to the previous reader.

## Phase 2. Fly

Pilots can reopen the release they saved and confirm what they flew from Dispatch, a manual entry, or a LogTen Pro import. The Phase 1 leg identifier ties together records when the match is established.

1. Add an explicit **Save to timeline** action to Flight Plan Brief. Store distinct owner-scoped release revisions, preserve their dispatch evidence, and link to a leg when identity is known. Hold ambiguous or unmatched releases for review. Keep the current clear and replace behavior for the active brief, and give saved timeline copies their own deletion action. Preserve existing delay reports and link them only when ownership and identity are established.
2. Add Logbook drafts, confirmations, and amendments. Open the linked draft from Dispatch and allow standalone entries. Capture actual OUT, OFF, ON, and IN where known, and preserve independently reported durations, role, and landing counts. Provide reviewed **LogTen Pro Export Flights (Tab)** imports and a confirmed-entry CSV download.
3. Expand **Search flights** to saved release revisions and confirmed flight entries. Show the details that matched on the schedule, release, or logbook and link to the authorized source. Keep unresolved observations available in their source workflows. [Release and logbook model](FEATURES_END_TO_END.md#storage-and-ownership), [Logbook and LogTen Pro](FEATURE_LOGBOOK.md), [Global search](FEATURE_GLOBAL_SEARCH.md)

**Release checkpoint**

- Repeated uploads, preliminary releases, out-of-order revisions, and changed routes preserve revision history and the chosen release. Clearing or replacing the active brief leaves explicitly saved releases and existing delay reports available. A failed save or link leaves the current workspace usable.
- A pilot can confirm and amend a linked or standalone entry. Reported durations and confirmed actuals survive schedule and release changes. CSV exports reflect the current confirmed revision. Where totals are shown, flight, simulator, and non-flying totals appear separately.
- The LogTen import accounts for every row, deduplicates exact and overlapping imports, and exposes changes to confirmed entries for review. Check the private sample locally and use synthetic fixtures in the repository. Verify that linked search results appear once, identify the matching source, and respect ownership and feature permissions.

## Phase 3. Review

Pilots can review flight history and the evidence behind audit findings. The transition is complete when the new workflows cover the supported legacy use cases and their data can be retained safely.

1. Add period reports from confirmed logbook revisions alongside existing delay history. Separate flight, simulator, and non-flying totals. Add links from reports, audits, and global search back to the authorized source records with the relevant context.
2. Deliver pay reconciliation using the published guarantee, accepted schedule credit, confirmed actuals, and optional payroll evidence. Reuse verified inputs from the bid pay calculator and version the actual credit rules. Preserve scheduled block, actual block, credit, and guarantee as distinct values. Show incomplete or unsupported cases with their missing inputs. Enable any automated night-time or currency results once their rules, inputs, and test cases are established.
3. Complete the dashboard, navigation, and export cutover after verifying parity. Preserve existing URLs and redirects where callers depend on them. Keep fleet administration in its current access boundary. Retire legacy storage only after every consumer and retention path has migrated and the rollback window has closed. [Reports and Audits](FEATURES_NAVIGATION.md#destinations), [Existing data and rollback](FEATURES_END_TO_END.md#existing-data-and-rollback)

**Release checkpoint**

- Period reports agree with confirmed entries, and delay history and bookmark links remain usable. Every displayed pay adjustment has a rule version, period, input evidence, and calculation basis. Verify examples for over-block and reroute treatment before making those calculations available.
- Account deletion, report access, exports, and search links respect ownership throughout. Compare old and new outputs with the enabled cohort and exercise rollback before retiring compatibility paths.

## Integration at each checkpoint

- Add schema in the phase that uses it. Back up and inventory existing data before migration. Keep user-initiated imports explicit and run any eligible backfill as a dry run first, then in restartable batches with outcome counts.
- Verify focused workflows through Sail. Exercise replay and concurrency on SQLite and MySQL where applicable. Check existing routes and outputs, cross-user access, and newly introduced failure modes. Run Pint when PHP changes and Larastan once at the checkpoint.
- Keep the previous reader available while comparing outputs. If cutover fails, disable the new entry points and preserve accepted data for forward recovery. [Migration and rollback detail](FEATURES_END_TO_END.md#existing-data-and-rollback)
