# Rainmaker-style generated pay table

Status: layout and data contract for [Pilot pay audit](FEATURE_PAY_AUDIT.md). The generated report is compared manually with Rainmaker in another window. It does not import, store, or calculate differences against Rainmaker values.

## Evidence and limits

The reference is Kalitta Rainmaker **Crew Pay Details**, Current revision, inspected December 4, 2026. Inspection covered the main daily table, expanded REG and DOFF columns, activity details, report summaries, and Primary Payment preview. Supporting label definitions came from the supplied `Rainmaker Instructions.pdf` and `rainmaker_agent_usage_guide.md`; those definitions describe the application, not contractual eligibility.

Observed December columns are marked **Live** below. Other codes are marked **Guide**, which means documented or previously observed in the supplied navigation guide, not verified in the selected December report. Bank ledger internals, alternate report revisions, all payment stages, a print-to-PDF output, and ordinary exports were not fully verified. Do not fabricate those layouts. Public examples must contain synthetic identities, routes and values; do not commit live payroll extracts or employee-specific report URLs.

The page stores many daily and summary amounts in read-only input fields, so text selection can omit them. This is why clipboard import is excluded. This document defines our generated view model independently of Rainmaker's DOM, hidden inputs or transient IDs.

## Page regions in display order

| Region | Generated layout and behavior |
| --- | --- |
| Title and controls | **Pay audit**, **Payroll month / Exact dates** selector, published month options or editable inclusive From/Through (UTC), resolved date bounds, Generate/Refresh, Save run, CSV, JSON, Print and **Payroll calendar PDF**. Use existing named routes and authorized app controls. Admins manage official periods/calendar sources in the existing Filament panel; pilot controls only select or view published data. |
| Identity and result header | Left: pilot display name, seat, fleet, line type, compensation context, selection mode/resolved dates, affected official periods, actuals cutoff, generated credit total and applicable line guarantee. Right: gross-pay bridge or an explicit incomplete state. Mark all values **Generated** and custom subperiods as partial. |
| Evidence/freshness | Capture generation time, source revision dates, missing categories, pending actuals, rule/rate versions and run ID. A generated timestamp is not Rainmaker's Recalculated date. |
| Crew profile, collapsed | Relevant employment, longevity, position date ranges; bank balances with reference dates and opening/closing type. Keep unrelated profile fields out. |
| Table controls | UTC/local display where supported, H:MM/decimal display, expand credit groups and expand daily activities. Default UTC and H:MM; totals show decimal hours above H:MM to aid visual comparison. |
| Daily grid | One parent row for every date in the selected inclusive range or resolved payroll month, including reviewed zero-credit days. Fixed identity columns, then dynamic credit columns. Headers and totals at the top; repeat totals and headers at the bottom for long reports. Out-of-range evidence used for attribution is identified separately. |
| Report Totals | Repeat generated Credit Hours Due and Line Guarantee with clear units and completeness. These are the same results as the header, not new earnings. |
| Bid Summary | MBPG, AWDBPG, ADJBPG. |
| Credit Summary | CRTMBG, MBGBAL, TLDON, ADLMBG, supported ABVMBG/ABVGUAR fields, CDHRS. |
| Day OFF / Premium Summary | TLDOFF and applicable overtime/premium rollups. |
| Other Credits / Earnings | PDTTL, mileage/other cash where supported, and independently represented additional earnings. Keep units visible. |
| Bid Period Pay Summary | Do not calculate BPBWP, ADJBWP or BPBWD in v1. A collapsed reference note can identify these as Rainmaker payment-allocation fields deferred with biweekly settlement. |
| Calculation details | Daily/summary drill-down links to logbook revisions, supporting observations, rule records and formula components. Explain inclusion, exclusion and missing inputs. |

Reuse the app's Aviation Blue/Compass Gold palette and light/dark tokens. Keep codes and numbers compact with tabular/monospaced numerals; avoid a stack of large metric cards ahead of the table. Recreate the information hierarchy rather than Rainmaker's legacy styling.

On desktop, keep the table wide enough for direct visual comparison, with a sticky header and date/activity columns. On mobile, contain horizontal scrolling within the table; provide a selected-day detail view and a clear scroll affordance. All expanders need names, keyboard support and expanded state. Tooltips must also be accessible through focus or a details control. Do not shrink numeric text to fit all columns.

Print the selection mode, resolved dates and official period versions, cutoff, completeness, column units, generation/rule versions and selected expansion state. Repeat column headings on page breaks, avoid clipped rightmost columns, and show continuation labels. Use an appropriate landscape table layout. Do not print collapsed activity details by default; offer a full-detail print option. Never imply the output is an employer-issued statement.

## Header mapping

| Rainmaker label | Our field | Meaning |
| --- | --- | --- |
| Employee | `pilot_display_name` | Authenticated pilot; employee number is optional private profile data, not required for this feature. |
| Position / Domicile / Fleet | `seat`, `fleet` | Seat and fleet come from the pilot's profile and are frozen in each saved run. Fleet is one current value with no dated history; Kalitta fleets currently have no pay difference (owner decision, 2026-12-05). Kalitta pilots are home based, so domicile is not shown or recorded. |
| Period | `selection_mode`, `period_label`, `starts_on`, `ends_on`, `official_period_revisions` | Payroll month resolves an admin-published compensation definition; exact dates are a personal inclusive UTC view. Neither automatically uses calendar-month boundaries. Include full dates and affected entitlement periods in our data. |
| Line Type | `line_type` | Verified hard/reserve/composite/other category, not an inference from a generic flight prefix. |
| Status / Payable | No employer-status equivalent | Show our calculation status instead. Never copy **Payable: Yes** into a generated payment claim. |
| Credit Hours Due | `credit_hours_due` | Rule-supported generated total with inclusion bridge. It is neither gross nor net money. |
| Line Guarantee | `line_guarantee` | Applicable published/adjusted guarantee with its evidence and eligibility. |
| Start Date | `employment_start_on` | Not a substitute for adjusted pay-longevity date. |
| Modified / Imported / Roster Changed / Recalculated | `source_versions`, `generated_at` | Preserve our own source timestamps with labels identifying their actual meaning. |
| Revision: Current / Final Award / Initial Bid Award | `award_revision`, `schedule_revision`, `run_id` | Show our source revisions separately. No Rainmaker revision selector or synthetic employer revision. |
| Primary / Secondary / Remaining / Supplementary Payment; Balance Due | Deferred | These are payment-stage views, not four additive amounts and not a credit-to-cash conversion. |

## Daily grid

Column order follows the reference where applicable: expand, **Day**, **Src**, **Details**, **EQP**, regular group, absence/other credits, **1N7**, day-off group, separate premium bases, per-diem/mileage, **DYMBG**, **DYBWP**, explanation control. Generate a deterministic order from the registry and retain additional supported codes. V1 can omit DYBWP because payroll allocation is deferred; never show a manufactured zero.

| Fixed column | Generated contract |
| --- | --- |
| Expand | Expands this day's activity details; use a distinct control for credit-group columns. |
| Day | Display day number, with full date on focus/detail and in exports. A period can include two dates with the same day-of-month; internal identity is the full date. |
| Src | Use our documented badges, such as **Logbook**, **Schedule**, **Manual**, or **Mixed**. Rainmaker's S/M/A codes were observed but their formal definitions were not verified. Do not impersonate them. |
| Details | Compact route/activity summary; preserve operating, deadhead, reserve, training, absence and off-day distinctions. A blank assignment remains unknown unless reviewed as off/zero. |
| EQP | Source equipment/type codes with provenance. Do not map a tail or type to payroll qualification without evidence. |
| Explain | Opens our calculation and source links. Do not recreate Rainmaker's Pay Queries, Approve checkboxes, credit editor, Recalculate or expense-submission actions. |

Top and bottom totals are duplicate presentations of the same subtotal. REG and DOFF are composed parents; expanding their children never changes the payable result. Show subtotal completeness per column. A partial sum may be useful but must be labelled **Known subtotal; N inputs missing**.

## Credit column registry

The registry defines display and units; the rule layer determines inclusion and formulas. One code can appear outside a family in a particular report. In the inspected report, 1N7 appeared as its own column. Do not force it into DOFF merely because a guide lists it in that family.

| Code | Label / evidence | Type | Treatment |
| --- | --- | --- | --- |
| REG | Regular Pay Credits · Live | Credit duration | Parent of applicable regular children; never add parent and children. |
| BLKCR | Actual Flight Block · Live | Credit duration | Operating block credit under the applicable rules; preserve raw actual block separately. |
| DHD | Deadhead, Commute and Relocation · Live | Credit duration | Verify mode, carrier category and scheduled/actual basis. |
| RSRV | Reserve Status · Live | Credit duration | May be the top-up within a daily minimum; do not add an extra full minimum. |
| INSTR | REG component in company instructions · Guide | Unverified | Preserve definition as unresolved until the applicable rule/unit is verified. |
| SICK | Sick · Guide | Credit duration | Absence compensation and bank usage have different ledgers. |
| Vacation-related code | Actual code not verified · Guide | Unverified | Use a clearly labelled app vacation component until a verified Rainmaker mapping exists. Do not invent an observed code. |
| DOFF | Day Off credits · Live | Credit duration | Parent of qualifying day-off children. |
| OTBLK | Actual Block credit on a Day Off · Guide | Credit duration | Keep ordinary hours, additional pay and premium basis distinct. |
| OTDHD | Day-off family · Guide | Credit duration | Exact definition/rate mapping requires verification. |
| OTMIN | Min day credits for work on Day off · Guide | Credit duration | Determine whether a top-up or alternative before summing. |
| OTRSRV | Reserve credits on a Day Off · Live | Credit duration | Verify qualifying off-day and reserve treatment. |
| OTTRNG | Day-off training component · Guide | Credit duration | Verify current mapping and overlap with training credit. |
| 1N7 | Credits due on fourth occurrence · Live | Credit duration | Count qualifying unpaid assignments, not text labels alone. |
| CBT | Computer Based Training · Guide | Credit duration | Distinguish qualifying course types/completion. |
| COVTST / DRGTST | Non-flight credits in instructions · Guide | Unverified | Verify actual code definitions and additional-credit treatment before use. |
| OTPREM | 50% premium for overtime block · Guide | Premium basis | Display unweighted basis and applied weight separately when verified. |
| PPOTBLK / PPOTPRM | Carry-in protection worksheet codes · Guide | Unverified basis | Require the worksheet/rule mapping; do not assume a standalone earnings formula. |
| 200OT | Premium-related bucket · Guide | Unverified basis | Determine whether value is already weighted. |
| 6.0 | Premium-related bucket · Guide | Credit duration if verified | The code alone does not establish six hours or a late-return entitlement. |
| PDDOM | Domestic Per Diem Day · Guide | Decimal day quantity | Not hours and not money. |
| PDINTL | International Per Diem Day · Live | Decimal day quantity | Not hours and not money. |
| MILES | Business-vehicle mileage · Guide | Distance | Keep rate and reimbursement cash separately. |
| DYMBG | Daily prorate of monthly bid period guarantee · Live | Allocation duration | Explanatory allocation, not an extra earning. |
| DYBWP | Daily bi-weekly pay credit · Live | Allocation duration | Deferred payroll allocation; omit from generated v1 totals. |

Display supported relevant columns even when the reviewed amount is zero. Include an evidence-backed entitlement with a missing amount as an unknown column. A hidden/collapsed column must not hide its incomplete status from the report. Do not add every documented code to every pilot's table when it is irrelevant; the expanded legend can list unsupported mappings separately.

## Activity detail table

The inspected nested table used these visible headings in order:

| Heading | Generated source and limits |
| --- | --- |
| Details | Activity classification and source description. |
| Flt / Seq / Eqp | Flight/activity identifier, sequence and equipment. Keep original values and normalized identity separately. |
| DHD / DD / POS | Deadhead/descriptor/position fields. Preserve source labels; DD and every position variant are not fully decoded here. |
| ORG / DST | Verified route endpoints; retain raw airport spelling in evidence. |
| STD / STA | Scheduled departure/arrival from accepted schedule, with full dates/time basis in detail. |
| ATD / ATA | Actual block OUT/IN from confirmed logbook when established. Keep unknown actuals blank with an accessible missing label. |
| SkdFlt / ActFlt | Raw application descriptors; the inspected values could be `Sched`, so they are not reliably numeric durations. Our table can omit these unless a meaningful supported source exists. |
| SkdDur / ActDur | Scheduled duration and actual block duration, with basis shown. Neither is automatically the payable credit. |
| Time | Rainmaker tooltip says Time Credits, but inspected values differed from both actual duration and daily pay credit. Do not reverse-engineer or copy this formula. Use **Generated credit** as our explicit final column. |

Rainmaker had alternate hidden local/UTC timestamp cells with repeated STD/STA/ATD/ATA headings. Our view model stores each instant once plus its source basis; toggling display never adds another event. Use full dated instants for midnight and date-line crossings. A clock-only value cannot establish arrival date or duration.

## Period summary registry

| Group | Code | Reference meaning | Generated handling |
| --- | --- | --- | --- |
| Bid | MBPG | Minimum Bid Guarantee · Live | Applicable guarantee floor, conditional on eligibility/proration. |
| Bid | AWDBPG | Awarded Bid Period Guarantee · Live | Published award baseline, separately evidenced. |
| Bid | ADJBPG | Adjusted Bid Period Guarantee · Live | Explain every reduction/adjustment. |
| Credit | CRTMBG | Credits towards bid period guarantee · Live | Sum only eligible contributors; expose bridge. |
| Credit | MBGBAL | Balance of guarantee less credits towards it · Live | Guarantee top-up, not another full guarantee. |
| Credit | TLDON | Bid Period Total of Day On credits · Live | Selected base with guarantee interaction explained. |
| Credit | ADLMBG | Additional MBG due for AWDMBG · Live | Decomposition; do not add again when already in selected base. |
| Credit | ABVMBG | Actual credits above awarded guarantee · Guide | Distinct from ABVGUAR until mapping verified. |
| Credit | ABVGUAR | Above Guarantee · Guide | Trace contributing components and any overlap. |
| Credit | CDHRS | Total Credit hours due for bid period · Live | Report composition explicitly; not necessarily all rate-weighted gross components. |
| Off/premium | TLDOFF | Bid Period Total of Day off credits · Live | Rollup of eligible daily components, not an extra addition. |
| Off/premium | TDOTPREM / TLOTPREM | Total overtime credits; spelling varies · Guide | Use only a verified mapping, retain aliases as evidence. |
| Off/premium | TL200OT | 200% overtime credits · Guide | Verify weight and inclusion. |
| Other | PDTTL | Total Per Diem in Money · Live | USD cents, independent from credit totals. |
| Pay period | BPBWP | Bid period Bi-weekly pay · Live | Deferred. |
| Pay period | ADJBWP | Biweekly pay less BPADJ · Live | Deferred. |
| Pay period | BPBWD | Difference between biweekly pay and adjusted guarantee · Live | Deferred. A negative source value is not automatically lost pay. |

Do not normalize descriptive AWDMBG/ADJMBG to AWDBPG/ADJBPG without verified mapping. Preserve the distinction between source terminology and our canonical rule/component IDs.

The inspected preview had **Payment Type, Pay Code, Hours, Occurrence, Money** and a totals row. It is a payroll preview, not a gross/net statement. V1 does not reproduce this preview. A later payment ledger must prove the relationship between stages and actual paid checks before adding them.

## Generated data contract

This is a logical DTO/serialized-run contract, not a required physical table per row or field. Names are proposed. Resolve implementation naming against existing DTO conventions.

| Object | Required fields |
| --- | --- |
| Report | Schema version, owner/audit/run IDs, compensation context, selection mode, requested custom bounds or month label, resolved full bounds, official period IDs/revisions, calendar source/version when used, cutoff, generated time, evidence coverage, rule/rate/rounding versions, daily rows, summary groups, gross bridge. |
| Day | Full `date`, source kinds/references, activity summary, equipment, cells keyed by code, activity details, completeness and review reasons. |
| Activity | Stable same-owner leg/activity/entry ID when known, confirmed revision ID, classification, identity, scheduled/actual instants, block basis, raw durations, attributed period, source references and eligibility. |
| Cell | Code, unit, state, exact value, display value, role, component IDs, source references, rule reference and explanatory formula. |
| Column | Stable code, label, tooltip/provenance, unit, order, optional parent, composition rule/version, applicability, expandable children and default visibility. |
| Summary | Group, code, typed value, contributing component IDs and guarantee/weighting bridge. |
| Gross component | Unique ID, earned period, rate interval, eligible credit/basis, multiplier, exact amount, rounded cents, inclusion role and evidence. |

Cell states are `known`, `unknown`, `needs_evidence`, `unsupported`, and `not_applicable`. A known zero has a numeric zero; all other states have a null value and a reason. Screen blanks are presentation only; exports retain state and reason. Composition roles are `activity_basis`, `leaf_credit`, `composed_parent`, `guarantee_floor`, `guarantee_top_up`, `premium_basis`, `allocation_only`, `rollup`, or `cash`. They make duplicate counting reviewable; they do not replace the rule engine.

Use integer source seconds and exact rational derived credits when a percentage produces sub-second fractions. Store money as integer cents at settlement/display boundaries and exact rational cents during calculations. Day quantities and distance use explicit decimal strings with units. No floating-point currency sums. Preserve source decimal-hour precision and distinguish it from rounded H:MM.

Synthetic cell example:

```json
{
  "code": "BLKCR",
  "unit": "credit_seconds",
  "state": "known",
  "exact_value": {"numerator": "29100", "denominator": "1"},
  "display": {"hhmm": "08:05", "decimal_hours": "8.08"},
  "role": "leaf_credit",
  "component_ids": ["example-flight-credit"],
  "sources": [{"kind": "logbook_revision", "id": "synthetic-revision", "fields": ["out_at", "in_at"]}],
  "rule": {"id": "operating-actual-block", "version": "example-supplied-edition"},
  "formula": "Confirmed IN minus OUT, one credit hour per block hour"
}
```

The full report is a projection of unique calculation components. Render/export the same view model so expanding rows, changing units, printing and exporting cannot change totals. Unknown required inputs prevent a complete total; show supported subtotals with their scope. Provide no automatic Rainmaker match, difference, approval or paid status.
