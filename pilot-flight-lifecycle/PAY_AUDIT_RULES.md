# Pay calculation rules and acceptance

Status: implementation contract for [Pilot pay audit](FEATURE_PAY_AUDIT.md). Generate independently supported pay tables for manual comparison with Rainmaker. No Rainmaker ingestion or automated differences. [Layout and typed values](PAY_AUDIT_RAINMAKER.md)

## Evidence before entitlement

The supplied `2021_CKS CBA_Final.pdf`, Part I for pilots, is the primary starting source. In the reviewed edition, printed page plus 12 gives the physical one-based PDF page. Verify the edition/page layout before reusing offsets. Section 5, printed pp. 25–29 / PDF pp. 37–41, was read directly for the compensation rules below. Other cited sections are retrieval starting points requiring full-clause verification, exceptions and current applicability before enabling their rules.

The supplied edition's cover dates do not establish that every provision applies unchanged to a later event. Record amendments, LOAs, interpretations and rate applicability by effective date. The existing rate file identifies the Appendix 5-A January 2024 column and a prior applicability confirmation; that does not automatically resolve every contractual rule. The company Rainmaker instructions explain labels and workflow and cannot override the contract.

Every enabled rule needs: stable ID/version, agreement and effective-status evidence, part/section, printed/PDF pages, trigger, input units and time basis, exceptions, formula, guarantee treatment, stacking/offsets, attributed period, rounding policy, required evidence and explanation template. Distinguish a sourced clause from a user-confirmed interpretation and from a product display convention.

Use `verified`, `conditional`, `needs_contract`, `needs_evidence`, or `unsupported` for rule outcomes. A user assertion can supply a fact without verifying the governing contract. Continue supported arithmetic while leaving unsupported entitlements out of the confirmed total. No full-audit success label is justified by matching a subset of known values.

## Actual-flight adapter

1. Start with authenticated owner and current confirmed logbook revisions. An amendment draft does not replace the confirmed revision. Exclude simulator entries from operating flight block. Review positioning/ground under their own pay rules, and apply the confirmed Kalitta employment/assignment scope.
2. Prefer valid actual `out_at` and `in_at`, whose date and time basis are established. Their difference is actual block. Preserve `total_seconds`, `air_seconds`, PIC/SIC and source text independently. If reported total disagrees with OUT/IN, retain the discrepancy and chosen basis; do not hide it because the logbook editor uses a display threshold.
3. A reported duration can supply block only when the pilot explicitly establishes that it represents actual payable block for that entry. Store that assertion and source. Missing OUT/IN plus an unclassified total is `needs_evidence`. Never subtract crew-rest/relief time or use PIC/SIC duration to calculate payroll block without an applicable rule.
4. Keep exact seconds until the declared rule's rounding boundary. `4.38` decimal hours is 15,768 seconds, not 4:38. Logbook decimal rounding differences must remain distinguishable from missing flying.
5. Prefer the same-owner leg/duty association when available: the logbook entry's linked leg, then that leg's duty link (see [Duty links](#duty-links)). If matching is necessary, use source occurrence IDs, then flight number/suffix + route + dated departure/sequence; show ambiguous matches for review. Duration agreement alone is not identity proof. Never reuse one entry for multiple repeated sectors or merge them solely because the route matches.
6. Select enough neighboring-period evidence to establish complete transitioning duties. The report's date filter is not the contractual attribution algorithm. Keep flight date, actual departure day, duty dates and attributed compensation period separately.

The adapter reads the existing logbook; it does not implement a second LogTen importer or edit flight facts. Changes to actuals use Logbook's confirmation/amendment workflow, then a new audit run.

### Duty links

Owner decision (2026-12-07): the pay audit ties flights to duties through the schedule's duty links. A confirmed logbook entry reaches its duty through two same-owner links: `logbook_entries.pilot_flight_leg_id` to the leg, then `pilot_flight_legs.schedule_activity_id` to the duty. Do not rebuild the grouping from times inside the audit.

- **What the link establishes.** The leg's scheduled departure falls between the duty's scheduled report and release, and both are active and on the same trip. `DutyLegLinker` derives it after each schedule import and resolved review. The link is planned schedule evidence, not proof that the pilot reported, flew, or was released at those times. Actual block still comes only from the confirmed logbook revision.
- **What it supports.** Grouping a day's flights into one duty period for daily minimums and overlap checks; complete duty boundaries for transition attribution (§5.M), so legs of one duty are attributed together; and the scheduled duty window as context for duty on a day off (§5.L.2), where the pilot's stated report and release remain the measured hours.
- **When it is missing.** An unlinked leg, a standalone logbook entry, or a leg saved before the link existed has an unknown duty, not "no duty". Show it as needing evidence where a rule depends on the duty, and keep supported per-flight credits. A link can appear on the next schedule import; never infer one from a matching date alone.
- **Reproducibility.** A saved run records the duty ID, revision and report/release it used for each flight. Reopening names a changed, added or removed duty link, like other changed schedule evidence, and never recomputes the run.

## Rule inventory

These rules are conditional on the applicable agreement and complete eligibility facts. A UI code is a presentation mapping, not proof that the trigger occurred.

| Rule | Calculation and required distinctions | Primary starting point |
| --- | --- | --- |
| Base and guarantee | Compare applicable MBPG, accrued eligible PCH and bid-line guarantee; select the greatest applicable base. Supplied MBPG is 64 PCH; composite minimum is 70. Preserve availability/proration, qualification, line category and published guarantee separately. No universal 64-hour floor for unsupported categories. | Part I §5.C–F, printed 25–26 / PDF 37–38; §17.E/F for eligibility. |
| Operating flight | One PCH per actual block hour, assigned to the segment's departure day subject to the separate transition rules. Do not invent a general per-leg greater-of-scheduled rule. | §5.E, printed 26 / PDF 38. |
| R1/R2/R3 | For performed reserve of any length, greater of four PCH/day or actual PCH performed for the day. Account for existing flying/deadhead credits when building the daily minimum. Reserve assignment eligibility and pay are separate questions. R4 earns no reserve pay credit (§25.D.6, printed 188 / PDF 200). | §5.G, printed 26 / PDF 38; §§17.Q and 25. |
| Passenger air deadhead | 50% scheduled block, segment by segment. Carrier category and schedule evidence are required. | §5.H.1, printed 26–27 / PDF 38–39; §19. |
| Non-passenger air deadhead | 50% actual block, segment by segment. Do not infer passenger status from a blank tail or equipment field. | §5.H.1, same pages. |
| Surface deadhead | 50% actual nonlocal drive time, subject to §19.G.4. Locality, published/assessed-time exceptions and geography require evidence. A generic ground activity is insufficient. | §5.H.2, printed 27 / PDF 39; §19.G. |
| Vacation | Four PCH per qualifying day (four hours of Flight Pay, §8.B); a Personal Day is also four PCH (§8.L.3). A vacation Day runs 0000Z–2359Z (§8.M.1). No duty is required on vacation (§8.C.1), and a vacation Day on an SDFDO is not deducted from the bank (§8.C.2). §8.B keeps pay at no less than MBPG in a Bid Period with vacation, if the pilot was available for the other scheduled Duty Days. Track bank debit independently. | §5.I, printed 27 / PDF 39; §8.B–C, printed 47–48 / PDF 59–60; §8.L–M, printed 53–54 / PDF 65–66. |
| Sick | Sick leave earns no daily credit. Sick leave pay brings Monthly Pay up to MBPG at the end of the Bid Period and never above it; the bank is debited one Day for each Day needed, or one Day as an administrative charge if credits already exceed MBPG. A Hard or Composite Line holder who uses sick leave on the line's first Duty Day loses the Line Guarantee. Sick Days are not charged on an SDFDO, and vacation takes precedence. Bank reduction is not itself a dollar earning or proof of lost credit. | §5.J, printed 27 / PDF 39; §7.C.3, printed 42 / PDF 54; §7.C.5, printed 43 / PDF 55; §7.G, printed 45 / PDF 57. |
| Taxi | A taxi-only report uses actual repositioning block with a one-PCH minimum. Repositioning within a flight duty uses block-to-block credit. Prevent overlap with operating block. | §5.K, printed 27 / PDF 39. |
| Open Time on SDFDO | Supplied §5.L.1.b provides hours flown × 1.5 above MBPG for the qualifying Open Time duty assignment. Read §5.D.2 and §17.M together; define whole payment versus base/premium presentation once. A blank calendar day is not SDFDO evidence. An explicit `OFF` on the pilot's awarded Lines PDF line establishes the initial scheduled-off baseline (§2, §17.D, §17.G). It is not enabled as a source: the governing award revision is unknown, and later changes need their own evidence. See `CREW_BIDS.md` S9 and [SDFDO findings](K4_SDFDO_Contract_and_Bid_Process_Findings.md). Picking up Open Time does not remove the day's SDFDO basis. | §5.D.2, printed 25–26 / PDF 37–38; §5.L.1, printed 27 / PDF 39; §17.M. |
| Non-flight SDFDO | Greater of four PCH, the assignment's specific PCH or actual duty hours, above Monthly Guarantee, with the reserve caveat in the clause. Verify training/deadhead/reserve interactions; do not stack alternative minima. Training on an SDFDO also meets §5.N.5 (4 PCH in addition to MBPG); do not stack the two until their interaction is interpreted. **Implemented (`cba-2021-rules-9`):** one amount per Day, from the pilot's report and release in UTC (Duty from report to release, §18.B). Performed R-1 to R-3 with no further assignment pays 4 PCH; reported standby above it is named, not credited. Training is paid once, reading §5.N.5's 4 PCH as the assignment's PCH (provisional, a condition). A Day with flying (§5.L.1) or R-4 is not calculated (`cba-2021-rules-10`). | §5.L.2, printed 28 / PDF 40; §18.B, printed 131–132 / PDF 143–144; §25.A–C, printed 183–185 / PDF 195–197; §5.N.5 where applicable. |
| One-in-seven | No more than three unpaid company-assigned one-in-sevens per bid month; four PCH for each additional qualifying occurrence. Count qualifying unpaid occurrences, trace any already paid above guarantee, and record applicable interpretations. Four labels in an incomplete roster do not establish entitlement. A layover or `OFF` cell is not a company assignment: §17.D.8 requires notice before the day and §18.G.3 forbids retroactive assignment. | §5.D.6, printed 26 / PDF 38; relevant §17/18 evidence. |
| Training | Under 16 scheduled training days: four PCH per qualifying day. At least 16 days: Monthly Guarantee branch. New-hire training has its own rule. Do not sum daily training plus a guarantee that already covers it. §5.N.2 counts Days *scheduled* in the Bid Month; Days recorded after the fact may be fewer, so a daily credit from recorded Days is conditional. Which Monthly Guarantee §5.N.3 means is not settled. | §5.A and §5.N.1–3, printed 25, 28 / PDF 37, 40. |
| CBT | CQ examinations completed: four PCH above MBPG, read as paid in addition to Monthly Pay like §5.L.1.b (a recorded interpretation, not CBA text). Qualifying special/FAA-required tested CBT: one PCH, counted toward Monthly Pay. Preserve completion/course evidence and overlap restrictions. | §5.N.4, printed 28–29 / PDF 40–41. |
| Miscellaneous | Maintenance: $25 per hour or fraction under supplied §5.O. Random drug/alcohol test: one hour above MBPG under §5.R. Do not infer other testing codes from their names. | §5.O/R, printed 29 / PDF 41. |
| Overrides | Check Airman minimum $15/hour on flown/credited hours and applicable base; non-Check-Airman simulator instruction has a separate minimum $15/hour including brief/debrief. Use effective appointment, rates and eligible basis. | §5.Q, printed 29 / PDF 41. |
| Transition | All PCH for the covered duty assignment originating in one period and scheduled into the next is paid in the new period under §5.M.1; §5.M.2 governs monthly attribution during transition. Preserve complete duty boundaries and both periods. A month crossing does not automatically earn a premium. | §5.M, printed 28 / PDF 40; definitions and §17.K. |
| Carry protection / excess days | Compare awarded and actual credits using the applicable validated protection and daily/duty attribution. Keep excess-day eligibility/elections separate from ordinary transition credit. The repository contains user-confirmed scenarios; validate them as such before generalizing to other pilots. | §§5.M, 17.D.7 and 17.K; see `CREW_BIDS.md` contract-review findings. |
| Late travel home | Verify all cutoffs, arrival locations, travel elections, exceptions and overlap. The §17.A.1.e trigger uses BOTH missed contiguous-48 arrival by 1900Z AND missed resident-airport arrival by 2359Z on the last scheduled duty day. Separate travel-commencement provisions have different triggers. Do not map every case to an automatic `6.0` credit. | §17.A.1 and footnote, PDF 119–120; §17.A.6, PDF 125–127. Requires complete primary review before enabling. |
| Hostile area | Qualifying assignment and layover remedies differ; require dated designation and rule evidence. International geography or a regional tag is insufficient. | §5.D.4–5, printed 26 / PDF 38; §24.B. |
| Per diem / mileage | Use full qualifying timeline, applicable effective rates, geography, start/end and fractional-unit rules, exclusions and mileage evidence. Keep quantities separate from money. | §6, PDF 45–52; applicable §17/19 clauses. Requires complete primary review before enabling. |

The first release includes interfaces and evidence handling for every agreed category. Enable a formula only after its rule and test cases are verified; an unsupported or conditional component remains visibly incomplete instead of receiving a guessed value.

## Build a component graph

Generate unique components first and project them into daily rows and period summaries. Each component identifies its earning period, source fact/revision, rule, exact basis, weight, rate, inclusion and offsets. A presentation row can reference an existing component without adding money again.

| Layer | Contains | Never sum together as independent earnings |
| --- | --- | --- |
| Activity facts | Scheduled/actual block, duty, logged total, SIC, reserve windows | Logbook categories that overlap; actual block plus the same credit. |
| Daily leaf credits | BLKCR, DHD, reserve top-up and other eligible components | REG plus its children; DOFF plus its children. |
| Period base/rollups | Guarantee candidates, top-up, day-on total, CDHRS | Daily credits plus their rollups; full guarantee plus already-covered credits; ADLMBG plus a selected base already containing it. |
| Additional/premium money | Whole additional payment or a clearly defined base/premium decomposition | Premium basis at full rate plus its already-weighted whole payment; two alternative remedies. |
| Cash outside wages | Per diem, mileage, reimbursements with documented treatment | Day quantities/miles with credit hours; reimbursement cash with wage gross. |

Keep absence credits, premiums and miscellaneous money outside the headline CDHRS when the verified mapping requires it, with a bridge explaining where each appears. Recreating a CDHRS number alone is not a complete gross-pay calculation.

A common illustrative base bridge, only where the applicable inputs/rules support it, is:

```text
selected_base = max(eligible_MBPG, eligible_accrued_credit, eligible_line_guarantee)
guarantee_top_up = max(0, selected_base - eligible_accrued_credit)
ordinary_pay = eligible_credit_pay + guarantee_top_up_pay
gross_wages = ordinary_pay + unique_additional_pay + unique_miscellaneous_pay
cash_before_employee_taxes_and_deductions = gross_wages + separately_verified_reimbursement_cash
```

If rates change within the period, retain dated credit/rate intervals and the verified guarantee weighting; one total multiplied by one current rate is insufficient. Reuse applicable rate-resolution code, not an unexamined end-of-month rate. Store exact rational cents and apply a declared cent-rounding policy. Separately show rounded presentation lines and any rounding reconciliation. Credit rounding and money rounding are different policies.

## Time and attribution

- Store the pilot's selection mode, exact inclusive bounds, official compensation-period revisions and UTC departure/duty instants where known. Payroll-month selection resolves the admin's published boundaries. Exact-date selection remains a personal view; it never changes the official definition. Retain source flight dates and raw clocks/basis. A local display toggle changes formatting only.
- Signed H:MM applies its sign to the full duration: `-12:10` is -730 minutes. Use a signed audit formatter/parser for adjustments; existing positive logbook-duration helpers are not sufficient for every pay field.
- Sum seconds before display rounding. Half-deadhead credit can contain 30 seconds or finer fractions; round only at the documented boundary. An example 4:05 basis at 50% is exactly 2:02:30 before any display policy, not automatically a two-minute error.
- A delayed operating leg with scheduled block 8:00 and actual block 8:12 has 8:12 flight credit under supplied §5.E, before separate protections/eligibility. If actual is 7:50, §5.E alone gives 7:50; line/transition protection must be evaluated independently.
- Resolve midnight/date-line/DST with full dates and verified time basis. Do not add 24 hours to clock-only evidence and call the result confirmed.
- A carry-out duty can allocate to the next period even when a leg departed in the current period. Record allocation reasons and avoid paying the same component in both reports. Avoid using the existing logbook report's flight-date filter as the audit's entire candidate selection.

## Per diem and banks

Build per diem from a complete travel/duty timeline, partitioned by the applicable geography and rate intervals. Preserve raw times, rate version, fractional quantities, exceptions and overlap. Flight duration, a country label or a daily PDINTL value alone cannot establish the full allowance. Keep taxable wage treatment unresolved until payroll evidence supports it; v1 can show per-diem cash separately without claiming its tax exclusion.

For each bank and reference window:

```text
expected_closing = opening + accruals + signed_adjustments - usage
```

Opening/closing balances belong to specific dates and ledger types. A future projected closing is not a settled balance. Preserve usage units and applicable debit rules; never equate a bank debit with the pay credit or gross wages. With only opening and closing evidence, show the unallocated change and missing transaction coverage rather than inventing accrual or usage. Use an independent bank unit in exports even when formatted H:MM.

## Synthetic worked report

These are artificial complete-period inputs for testing a declared component mapping, not live payroll or universal Rainmaker formulas. Assume a qualified full-period pilot, constant illustrative $100/hour, published/adjusted line guarantee 72:00, eligible MBPG 64:00, and complete evidence for every included component. All unspecified reviewed dates have explicit zero eligible credit. The verified example mapping places 1N7 toward guarantee, while off-day flight pay is additional.

| Generated field | Value | Explanation |
| --- | --- | --- |
| BLKCR | 48:00 | Ordinary operating block. |
| DHD | 04:00 | Already credited deadhead, not eight hours of raw travel. |
| RSRV | 08:00 | Eligible reserve contribution after daily overlaps are resolved. |
| REG | 60:00 | 48:00 + 04:00 + 08:00, composed parent. |
| 1N7 | 04:00 | One additional qualifying unpaid assignment under the fixture's confirmed rule. |
| CRTMBG | 64:00 | 60:00 + 04:00. |
| MBGBAL | 08:00 | 72:00 selected base less 64:00 eligible credit. |
| TLDON | 72:00 | Eligible credit plus top-up; base is not 64 + 72. |
| ADLMBG | 08:00 | Difference between 72:00 award and 64:00 minimum; explanation only, already in base. |
| DOFF / TLDOFF | 04:00 | Same four flown hours on a qualifying off-day, presented once in the credit bridge. |
| CDHRS | 76:00 | Under this mapping: 72:00 + 04:00; premium is separately represented. |
| OTPREM basis | 04:00 | Same off-day flight basis, with 50% additional weight for money; not another four ordinary hours. |
| Gross wages | $7,800.00 | $7,200 base + one $600 off-day payment (4 × 1.5 × $100). Optional presentation decomposition is $400 base portion + $200 premium portion, never an extra $600 again. |
| Per-diem quantity / PDTTL | 4.00 days / $340.00 | Artificial $85/day; quantity is not four PCH. |
| Cash before taxes/deductions | $8,140.00 | Wage gross plus separate allowance cash; not net pay or evidence of payment. |
| Bank closing | 43:00 | Artificial 40:00 opening + 07:00 accrual - 04:00 usage. No addition to CDHRS. |

Also include a representative daily reserve/deadhead case: DHD 00:41 + reserve top-up 03:19 = REG 04:00 for a qualifying four-credit minimum. It is not 00:41 + another 04:00. This fixture does not itself establish that every reserve-labelled day qualifies.

## Focused acceptance matrix

Turn these scenarios into focused PHPUnit tests when implementation is requested. Keep public fixtures synthetic. Test observable behavior and calculation evidence, rather than mirroring private helpers.

| Area | Required scenarios and expected result |
| --- | --- |
| Owner and confirmed revisions | Another pilot's entry/leg/assertion/run/export denied, including direct Livewire actions. Draft excluded; amendment draft preserves confirmed facts; confirmed amendment requires refresh and leaves prior runs unchanged. |
| Payroll inclusion | Mixed-employer history, training, simulator, positioning, ground and operating entries remain distinct. Missing employer/assignment applicability is reviewable; no inclusion by aircraft type alone. |
| Actual block | OUT/IN versus total/SIC/air; duration-only reviewed block; source disagreement; missing timestamps; valid zero; exact decimal seconds; no bunk subtraction. Missing facts cannot produce a complete credit. |
| Identity | Repeated same-day route/flight, suffix changes, ambiguous date/airport aliases and linked canonical leg. No one-to-many accidental reuse. |
| Attribution | January/February/March compensation boundaries, adjacent-month legs, multi-leg transitioning duty, midnight/date-line and supported local conversion. One component belongs to its rule-determined period once. |
| Date selection | Payroll month and identical custom bounds select the same activity scope. Custom partial periods, multiple periods, leap/year boundaries, invalid/inverted ranges and missing official definitions preserve their meaning. No repeated or invented prorated monthly guarantees; activity-date subtotal and attributed period pay remain distinct. |
| Calendar administration | Existing Filament admin resources/actions can version/publish definitions and calendar PDFs under admin/resource policies. Pilots can select/read/download published data without Filament access, but cannot write through panel URLs, resource actions or direct Livewire calls. Duplicate labels, overlaps, gaps, unpublished revisions, revised boundaries and replaced PDF sources are handled explicitly. Historical runs retain their resolved dates/provenance. |
| Daily minimums | Reserve plus deadhead top-up, flight exceeding minimum, ineligible/unknown reserve, R4 unsupported. Distinguish planned all-day reserve from evidence of performed reserve. |
| Guarantees | Actual below/at/above each eligible floor; composite/partial availability; published versus adjusted guarantee; unavailable qualification; dated rate/override change. Never sum alternative floors. |
| Premiums/protections | Whole 1.5× payment versus presentation decomposition, sick represented separately when applicable, four labels versus four qualifying unpaid one-in-sevens, conditional excess-day/carry and late-travel triggers, mutually exclusive remedies. Unknown rule stays conditional. |
| Per diem / banks | Fractional domestic/international intervals, rate change, overlapping periods, missing travel endpoints; opening/accrual/usage/adjustment/closing and projected balances. Keep credit seconds, bank seconds, days, distance and money distinct. |
| Generated layout | Every date in exact period, deterministic dynamic columns, composed parents/children, repeated display totals, missing/unsupported/zero states, full-date identity, known subtotal coverage and accessible explanations. Collapsing or toggling units leaves totals unchanged. |
| Gross bridge | Synthetic report above, split rates, unknown rates, separate cash allowance, premium outside CDHRS, rounding boundary. Employer contributions and take-home deductions are absent from wage math. |
| Save and retention | Same-input repeatability, idempotent save retry, concurrent assertion/run save, stale revision rejection, account deletion and source-link removal with frozen evidence. Exercise SQLite and MySQL behavior. |
| Exports and UX | Screen/CSV/JSON/print parity, signed/exact units, spreadsheet formula escaping, authorized download, no raw private payloads in logs; desktop/mobile, keyboard, themes and print pagination. |

Follow AGENTS during implementation: focused Sail checks, Pint after PHP changes, and Larastan once at the integration checkpoint. Record actual results, not proposed checks as completed.

## Supplied 2026 payroll calendar

Source: `2026 Payroll Calendar.pdf`, one page, SHA-256 `17618196f0e39602e014f5bcfdc38b8917b15a7aee3fc5dbc62ee924241c86a3`. Reviewed both extracted text and the rendered page. Keep the original PDF in the authorized calendar source workflow; it is not attached to this public documentation PR.

The headings are **1st Day**, **Last Day**, and **Check Date**. Horizontal separators pair two adjacent seven-day rows with one check date. Preserve both printed work windows when storing the source; their combined span is the grouped work window below. There are 27 groups, with 26 check dates in 2026 and one in January 2027. Do not generate the dates from an assumed 14-day recurrence; the printed November 25 date differs from the usual Thursday pattern.

This PDF sets the payroll-month bounds (owner decision, 2026-12-04). A payroll month is every work window whose last work day falls in that month. For 2026 this gives twelve gap-free months from January 1 to December 30. July and December have three windows (42 days); every other month has two (28 days). The first window ends in December 2025 and the last window's December 31 boundary starts 2027. `PayrollCalendar2026Seeder` publishes these months. The PDF does not specify W-4 settings, gross/net amounts, base advances or settlement allocation, and these months are separate from the bid calculator's `CrewPayPeriod`.

The following source-derived examples are distinct from the synthetic pay examples above.

| Grouped work window, inclusive | Check date | Reason to preserve it |
| --- | --- | --- |
| 2025-12-18 through 2025-12-31 | 2026-01-08 | Work and check years differ. |
| 2026-01-01 through 2026-01-14 | 2026-01-22 | One check covers both printed weekly rows. |
| 2026-01-15 through 2026-01-28 | 2026-02-05 | Check month is not earned-period identity. |
| 2026-11-05 through 2026-11-18 | 2026-11-25 | Preserve the explicitly printed Wednesday check date. |
| 2026-11-19 through 2026-12-02 | 2026-12-10 | Work window crosses months. |
| 2026-12-03 through 2026-12-16 | 2026-12-24 | Last check shown in December 2026. |
| 2026-12-17 through 2026-12-30 | 2027-01-07 | Calendar includes next-year payment evidence. |

The source states: **Per Diems are paid out on the last pay check in the following month.** Record this as a versioned employer payment-timing rule, separate from when per diem is earned. For November 2026, that points to December 24, 2026 on this calendar. That date does not determine the amount or establish that a payment settled. December 2026 per diem needs the complete January 2027 check calendar; the single January 7 entry does not prove the last check in that month.

V1 can expose the admin-published source PDF and its provenance, and show an evidenced payment date as informational context. Reading calendar dates does not bring biweekly wage allocation or take-home calculations into scope. If normalized calendar rows are implemented, retain calendar year/version, original weekly windows, grouped work bounds, printed check date and source page; admin review/publishing is explicit. Preserve exceptions and cross-year rows, and show missing future coverage rather than extrapolating it. Add focused cases for the table above, the per-diem next-month lookup, missing January 2027 coverage, calendar correction, PDF access and saved-run reproducibility.

## Later paycheck boundary

Biweekly/net work remains deferred. The future model must distinguish earned-period entitlement, already paid advances, outstanding settlement, unique payment/check identity, payment date and current-period advances. Primary/Secondary/Remaining/Supplementary previews can be alternative views; do not sum them without settlement evidence.

Future take-home calculations require independently verified wage/tax bases, employee pretax versus Roth/post-tax deductions, cadence, W-4 settings, current YTD limits, and payment-year official IRS/SSA/state rules. Employer retirement contributions are not employee deductions. Per-diem-heavy net/gross ratios are not a forecasting model. Do not embed tax brackets, a 29.54-hour advance, deduction rates or a personal paycheck split in this v1 feature.
