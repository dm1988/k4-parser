# Pilot pay audit

Status: checkpoints 1 and 2 are built and checkpoint 3 is in progress on `pilot-flight-lifecycle`; progress is recorded in the root [TODO.md](../TODO.md) and [FEATURES_IMPLEMENTATION.md](FEATURES_IMPLEMENTATION.md#phase-3-review). Owner decisions recorded December 4, 2026. Target integration branch: `pilot-flight-lifecycle`. Source review: `c3c9feafbf71364560407de689537eca17156138`.

This feature generates a pay table from the pilot's confirmed logbook and supporting assignment evidence. The pilot opens Rainmaker separately and compares the tables manually. Put it under **Review → Audits → Pay**. Preserve recognizable Rainmaker codes, daily rows, and summary groups. Use the app's existing visual language and accessible controls.

Read together:

- [Rainmaker layout and field dictionary](PAY_AUDIT_RAINMAKER.md)
- [Calculation rules and acceptance cases](PAY_AUDIT_RULES.md)
- [Logbook](FEATURE_LOGBOOK.md), [lifecycle model](FEATURES_END_TO_END.md), and [delivery phases](FEATURES_IMPLEMENTATION.md)

## Confirmed scope

| Decision | Required behavior |
| --- | --- |
| Flown-flight inputs | Read the pilot's existing confirmed logbook revisions on `pilot-flight-lifecycle`. Keep LogTen import and flight corrections in Logbook. |
| Date selection | Pilots choose a payroll month or exact inclusive From/Through dates. Admins manage the official compensation-period boundaries and payroll calendar in the existing Filament admin panel. A personal date range does not edit an official period. |
| Rainmaker comparison | Manual visual comparison against the separately opened Rainmaker report. Build a similar generated table; no clipboard, PDF, HTML or portal import. |
| First release | Daily credits, guarantees, premiums, per diem, bank reconciliation, and gross pay. Partial comparisons remain useful when some evidence is missing. |
| Later release | Biweekly allocation, payroll advances and settlement, payslip reconciliation, tax withholding, deductions, and net take-home estimates. Preserve the data boundaries needed for those additions. |
| Specification change | The original specification was documentation only, with no application code, migrations, production actions, or payroll edits. Pay amounts and flight examples are synthetic; explicitly identified calendar dates are transcribed from the supplied company PDF. |

The owner explicitly removed copy/paste import from scope after review. Do not build Rainmaker ingestion, reported-value entry, automatic differences, automatic login/scraping, browser extensions, PDF/OCR import, or query submission. The feature works without Rainmaker credentials or a live connection. The inspected page offered Print; no ordinary report-export workflow was verified. Hidden or inactive form text is not evidence of a working export.

## Source responsibilities

The logbook establishes flown facts. It does not establish every pay entitlement. Keep the following sources distinct and disclose their coverage.

| Fact | Preferred input | If missing |
| --- | --- | --- |
| Actual operating block | Current confirmed `LogbookEntryRevision`, valid OUT/IN, or a reported duration explicitly reviewed as actual block | List the entry as needing a pay basis; never substitute SIC, air time, release estimates, or schedule times. |
| Scheduled block and original assignment | Accepted owned schedule observations and linked award/package revision | Allow a dated private assertion with its source and an optional note. Mark unverified assertions accordingly. |
| Guarantee and seat/rate eligibility | Published line value plus dated employment/availability/qualification facts and applicable rate table | Withhold an expected guarantee or gross total that needs these facts; identify the required evidence. |
| Passenger/company-aircraft/surface deadhead | Confirmed positioning entry where present, plus mode, carrier category, schedule or actual basis as required | Request only the missing fields in the audit; do not require a fake flight-log entry for non-flight work. |
| Reserve, training, CBT, SDFDO, one-in-seven, sick/vacation | Accepted assignment evidence and confirmed private audit inputs | Mark unsupported or unknown. Absence from the logbook is not proof of no assignment. |
| Per diem | Full assignment/travel intervals, geography, applicable rates and exceptions | Allow sourced manual intervals and rates; flight block alone cannot establish per diem. |
| Banks | Dated opening/closing balances, accruals, usage and adjustments | Display balances with their reference dates; show an incomplete ledger until the bridge is supported. |

Every included entry must belong to the pilot and the Kalitta compensation context. A historical logbook can contain other employers, training flights, simulators, positioning, and ground entries. Scope inclusion by confirmed employment/assignment evidence; aircraft type or flight-number prefix alone is insufficient. Record the pilot's explicit inclusion or exclusion choice and source. Offer common exclusion reasons and an optional note. Keep unknown eligibility in review.

Do not use Rainmaker totals to drive the generated calculation. The inspected report is a layout reference, not a source of this pilot's actuals or entitlement. A manual audit assertion records its own source and verification status; it is not a captured Rainmaker comparison value.

## Branch integration

The branch implements logbook revisions. Inspect the target revision and live schema before implementation.

| Existing code | Reuse and limitation |
| --- | --- |
| `app/Models/LogbookEntry.php` and `LogbookEntryRevision.php` | Read `current_revision_id` and retain the revision ID used. An amendment draft leaves the last confirmed revision authoritative. `blockSeconds()` derives OUT-to-IN; `total_seconds` is a separate reported logbook duration. |
| `app/Services/Logbook/LogbookTotals.php` | Reuse owner/current-confirmed query conventions. Its flight-date period filter is a report filter, not a complete compensation-attribution rule. Load neighboring-period duty evidence for carry-in/out. |
| `app/Enums/LogbookEntryKind.php` | Existing kinds are flight, simulator, positioning, and ground. They do not encode all payroll classifications or carrier categories. |
| `PilotFlightLeg`, `ScheduleActivity`, `ScheduleObservation`, `ScheduleImport` | Reuse same-owner links, source revisions and duty/trip boundaries. Tie a flight to its duty through the leg's duty link (`pilot_flight_legs.schedule_activity_id`, see [Duty links](PAY_AUDIT_RULES.md#duty-links)); owner decision, 2026-12-07. Generic scheduled `block_minutes`, all-day reserve, or a cancelled assignment cannot become actual flown time. |
| `CrewPayPeriod` | Existing date conventions can seed verified admin definitions. January/February/March differ from calendar months. Resolve the audit through admin-published dates; store the exact version/bounds and expose conflicts rather than replacing source dates. |
| `CrewPayRates`, `app/Data/pay_rates.json`, `User::crew_pay_settings` | Reuse dated seat/longevity lookup and applicable settings with a frozen rate version. Verify supported dates and overrides. Existing applicability metadata is evidence, not an evergreen rate guarantee. |
| `CalculateCrewBidPay`, `NormalizeCrewBidPay`, `CrewBidPayEstimate` | Reuse exact-arithmetic and explanation conventions. These estimate scheduled gross under bid scenarios. Their reserve and carry assumptions must not be promoted wholesale to an actual-pay audit. |
| Existing logbook policies, feature gates, actions and view models | Follow the same authorization, revision checking and thin Livewire patterns. `FlightEvent` is fleet/admin data and is not the pilot's logbook. |

A pay audit reads flight facts and links back to their editor; it never writes to the logbook, schedule, shared bid package, or Rainmaker. Audit-specific entitlement assertions live in the audit. A flight-fact correction uses the existing Logbook amendment workflow and then creates a new calculation run.

## Pilot workflow

1. **Choose dates.** Select **Payroll month** from the admin-published definitions, or **Exact dates** with inclusive From/Through controls. Display the resolved full dates and UTC basis in both modes. Select Kalitta context, seat/fleet, rate/longevity profile, and actuals cutoff. Show source freshness, completed versus prospective coverage, and missing prerequisites. Pilots can view the applicable payroll calendar PDF. See [Date selection and calendar administration](#date-selection-and-calendar-administration).
2. **Load confirmed flights.** Show included logbook entries with revision, actual block basis, linked duty, and eligible-period allocation. Offer review of unresolved inclusion or missing block facts. Keep draft entries out of the baseline.
3. **Complete supporting evidence.** Pull accepted owned schedule/award facts where available. Let the pilot add reserve, absence, training, premium, per-diem and bank evidence with source, dates and an optional note. Preserve original assertions when amended.
4. **Generate the report.** Render the daily table and period summary groups defined in [PAY_AUDIT_RAINMAKER.md](PAY_AUDIT_RAINMAKER.md). Preserve source units, dynamic credit columns and expandable activities. Display unknown and unsupported amounts explicitly.
5. **Compare manually.** The pilot selects the same period in Rainmaker and compares dates, bucket codes and totals by eye, in separate windows or using the generated print view. Keep period boundaries, cutoff, units and completeness visible. The app has no Rainmaker-side values or automated match status.
6. **Explain a calculation.** Open a date or summary code to see activity facts, logbook revisions, rule/version, eligibility, formula and guarantee treatment. Surface internal inconsistencies, missing evidence and unsupported rules. User review alone does not establish that Rainmaker is correct or that an amount was paid.
7. **Save and export.** Save an immutable calculation run with input versions. Export the generated tables as authenticated CSV plus a printable report. Export normalized JSON for reproducible support when the pilot requests it. Include source/coverage metadata and exact/display units; protect spreadsheet cells from formulas.

Opening the audit with only logbook data must show a useful flight-block subtotal and the missing non-flight/guarantee coverage. A completed-flight subtotal is not the full period's payable credit. During an open period, display completed actuals separately from a clearly labelled scheduled projection; never compare a partial actual subtotal against a full-period report as though scopes matched.

## Date selection and calendar administration

Owner clarification: pilots can specify exact dates or a payroll month; admins manage official start/end dates. Treat user selection, monthly compensation entitlement, and payment scheduling as separate concepts.

| Concept | Authority and behavior |
| --- | --- |
| Payroll month | A published, versioned compensation-period definition for the employer/context and month label. Admins set inclusive start/end dates and date basis. Selecting it resolves those exact bounds; the label does not imply the first/last calendar day. |
| Exact dates | Pilot-selected inclusive From/Through dates, using the existing Flight time report's UTC-control pattern. This is a personal report view, not a new company pay period. Preserve the selection mode and resolved dates in links, saved runs and exports. |
| Payroll calendar | Admin-managed annual PDF and, where provided, separately reviewed work-window/check-date metadata. Pilots can open/download the published PDF. The owner confirmed (2026-12-04) that the calendar sets payroll-month bounds: a month is every work window whose last work day falls in it. Check dates do not prove a wage was paid. |

Offer a clear two-mode control, **Payroll month / Exact dates**. A month selection fills the resolved dates read-only; switching to Exact dates permits edits without altering the published definition. Validate both dates, ordering, supported range limits, and a valid published month/context selection. Do not require a payroll-month selection before showing a supported custom-range flight subtotal. If the official period is missing or conflicts with a source, keep exact-date reporting available while identifying the missing entitlement context.

For an exact-date range that cuts through a compensation period, label the view as partial. Show the in-range activity subtotal and the full-period guarantee/context separately. Do not award the full monthly guarantee to each subrange, prorate it by selected days without a governing rule, or sum overlapping range reports as independent wages. For a range spanning periods, calculate each affected compensation period once with its own versioned rules and show separate period summaries. Fetch enough out-of-range duty, award and availability evidence for protections and attribution; mark it as context. The selected activity-date window and the financially attributed period can differ, so explain the reconciliation bridge instead of forcing the daily subtotal to equal monthly pay.

Reuse the current `CrewPayPeriod` conventions only as a verified seed/template or explicitly labelled legacy fallback. Admin-published definitions are authoritative for the new audit. Never silently fall back to calendar-month bounds or rewrite the bidding calculator's behavior as part of this feature. Review that existing consumer separately if it is later migrated to shared definitions.

Admins can create and revise official periods, publish an annual calendar PDF, and correct their own definitions with an actor, timestamp and reason. Check duplicate labels and overlapping definitions within the same context; identify gaps and preserve intentional exceptions. Pilots have read/select/download permission, not administration permission. Enforce that boundary on direct requests and Livewire actions, independent of whether a button is visible. The PDF must be validated and served through authorized storage; no executable content, remote document retrieval or automatic PDF parsing is needed for v1.

**Filament administration.** Use the existing Filament admin panel for payroll calendars and official compensation-period definitions, following its resource, form, table and action conventions. Calendar management covers year/context, source PDF, provenance, publication status and revision history; related period management covers month labels, inclusive bounds and date basis. Put create/edit/publish/correction operations behind the existing admin access boundary and appropriate resource policies. Pilot-facing month/custom-date controls and published-PDF links remain in the pay-audit workspace. Pilots do not need Filament access to use the audit. Do not build a second calendar-management screen in the pilot workspace or change shared definitions through pilot audit assertions.

Published revisions and replaced calendars retain their prior version/provenance for saved runs. A calendar or boundary correction never silently changes a historical run; show a newer-version notice and let the pilot generate a replacement run. Distinguish draft versus published definitions and retain effective year/context. Verify period dates against their actual authority. For Kalitta, the annual payroll calendar is that authority: group its work windows by last work day.

The local UI was inspected read-only on December 4, 2026: Logbook links to a Flight time period report, whose form has **From (UTC)**, **Through (UTC)**, **Show period**, preset ranges and a date-preserving CSV link. Reuse its control/validation conventions while keeping payroll-month resolution and compensation attribution in the pay domain. No logbook values were edited, and no private flight values are included here.

## Records and reproducibility

These were the proposed records. Checkpoint 1 implemented them as `PayAuditRun`, `PayAuditInput`, `PayCalendar`, `PayCalendarDocument`, `CompensationPeriod`, and `CompensationPeriodRevision`; the audit itself is generated, not stored as a separate record. Inspect schema and naming before adding more. Keep the first implementation focused rather than building a generic payroll platform.

| Proposed record | Minimum responsibility |
| --- | --- |
| `PayAudit` | Owner, public ID, compensation context, selection mode, requested dates or payroll-month label, resolved bounds, referenced compensation-period IDs/revisions, input revision, actuals cutoff and status. |
| Official period definition and annual calendar | Admin-owned, context-scoped compensation month label/bounds/date basis and publication revision; separate annual PDF metadata/provenance and optional reviewed pay-run work windows/check dates. These shared definitions are not pilot-owned audit assertions. Inspect existing admin models before naming new records. |
| `PayAuditInput` | Versioned private non-flight/eligibility/guarantee/per-diem/bank assertions; source, actor, optional reason, effective dates, supersession and optional same-owner source links. |
| `PayAuditRun` | Frozen selection mode/resolved dates, official period revisions and calendar provenance when used, normalized inputs, logbook revision IDs and required facts, schedule/award revisions, assertion revision, rule/rate versions, rounding policy, results and evidence links. Reopening the run must not recompute it from today's source values. |

Store queryable identity/period/ownership in indexed columns; encrypt and hide private normalized evidence and financial payloads. Derive child ownership from required parents where practical and enforce same-owner optional links. A source deletion can remove its navigable link while retaining the minimum private snapshot necessary to explain the run, subject to account deletion. Do not retain unrelated crew names, login details, session tokens or entire source documents.

Repeated generation with the same owner, context, inputs, versions and policy returns the same results. Retried save requests must not duplicate a run. Recheck audit/source versions and ownership before saving; stale forms cannot overwrite newer assertions. Freeze the inputs and commit the run and its dependency references atomically. Verify actual concurrency behavior on SQLite and MySQL.

Later logbook amendments or rate changes mark the latest comparison as needing refresh. Retain prior runs and their results. A new run names every changed dependency and keeps old evidence reproducible. Do not silently advance a historical run's `current_revision_id` reference.

## Delivery checkpoints

Implement these as slices of the same first-release scope. Maintain outcomes in TODO and the existing lifecycle delivery plan; do not create another competing backlog.

| Order | Deliverable | Completion evidence |
| --- | --- | --- |
| 1 | Confirmed-logbook adapter, month/custom-date selection, admin period/calendar definitions and stored run | Owner/confirmation filtering, actual-block basis, resolved official dates versus custom ranges, admin/pilot permissions, PDF access, neighboring duty allocation, amendment/calendar refresh and repeatable historical output. Missing inputs remain visible. |
| 2 | Rainmaker-style generated tables | Synthetic view models, daily and summary fields, expandable activity detail, dynamic codes, units, missing states and print parity. No Rainmaker ingestion or automated comparison. |
| 3 | Rule-backed credits, guarantees and premiums | Independently verified contract cases, no duplicate parent/child or guarantee/premium additions, source-linked findings and unsupported-rule states. |
| 4 | Per diem, banks and gross bridge; exports | Separate units, dated rate/balance bridges, incomplete-source behavior, exact money arithmetic and safe authorized exports. |
| 5 | Cohort release under Review → Audits | Focused regression checks plus desktop/mobile, keyboard, light/dark and print review. A private owner-authorized comparison can establish live parity; public fixtures remain synthetic. |

No checkpoint may label the full audit reconciled while a required component is unknown. Full first-release coverage includes all agreed categories even when a specific category's entitlement must remain conditional pending contract evidence.

## Codex implementation handoff

When implementation is requested, start from the then-current `pilot-flight-lifecycle` branch. Read AGENTS, applicable rules and skills, these three pay-audit documents, and the existing logbook/schedule/pay implementation. Confirm installed versions and Sail availability before PHP work. Do not assume the design documents are proof of deployed schema.

Work on one delivery checkpoint at a time. Inspect existing model relationships and query paths before choosing schema. Reuse confirmed logbook revisions as the sole flown-flight input; supporting schedule data supplies planned/assignment evidence. Build the generated table for manual comparison only. Begin with typed values, narrow adapters and focused actions; keep calculation/query/authorization logic out of Blade.

Use the acceptance matrix in [PAY_AUDIT_RULES.md](PAY_AUDIT_RULES.md). Add only tests that cover real new behavior and failure modes. Follow the repository's focused Sail test, Pint-after-PHP and single final Larastan requirements. Record implemented behavior, actual checks and remaining limitations in TODO. This PR does not authorize dependency installation, automatic portal access or production migration.
