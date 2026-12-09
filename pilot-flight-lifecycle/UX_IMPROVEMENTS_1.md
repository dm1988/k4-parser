Improve Crew Compass’s roster → schedule → logbook → pay-audit workflow.

Implement the changes; inspect the existing repository and follow AGENTS.md first. Reuse existing models, services, components, and pay rules. Review pilot-flight-lifecycle/PAY_AUDIT_RULES.md and related workflow documentation if present.

Goal
A pilot should upload a roster, correct their schedule when necessary, record flights actually flown, and prepare a pay audit through a clear sequence of actionable steps.

Current browser observations
- /schedule imports roster PDFs and screenshots, shows import history, and links assignments to logbook entry creation.
- No manual schedule edit or remove controls are visible.
- Roster assignments, proposed bid assignments, and cancellations appear together.
- Cancelled and proposed flights still offer “Log flight.”
- A flown assignment can show both “Flown” and “Scheduled,” creating ambiguity.
- /logbook/entries/new?leg=... prefills flight identity and shows planned times separately. Actual times remain blank. Preserve this.
- /logbook and the flight-time report show two confirmed December 3 CKS 241 entries with the same tail: HKG–ANC at 9:54 and VHHH–PANC at 9:52. These are possible duplicates requiring review, not automatic deletion.
- /audits/pay immediately displays a large incomplete report.
- Preparation requirements are scattered across profile, logbook matching, flight confirmations, deadhead carrier classification, and day statements.
- Fleet is missing, preventing bid-award/guarantee lookup.
- The audit mixes missing user inputs, conditional calculations, and unsupported features.
- “What is not calculated” contains items described as calculated.
- Internal implementation labels such as schema versions and “checkpoint 4” appear in the primary user flow.

1. [x] Make schedule records correctable
Add visible actions to edit an assignment and remove it from the active schedule, with recoverability and history.

Keep the imported source intact; store user corrections with provenance.
- Show which values were imported and which were corrected.
- Preserve links to logbook entries and historical audit evidence.
- Removing a schedule item must not delete a confirmed logbook entry.
- Define and test how later imports interact with user corrections.
- Repeated imports must not duplicate assignments.
- Partial imports must not cancel assignments outside their declared coverage.
- Preview consequential import changes before applying them, especially cancellations and conflicts with corrections.

Inspect existing import behavior before changing it. Preserve valid reconciliation rules.

2. [x] Make assignment status and actions understandable
Distinguish assignment status, source, and logbook status.

Examples:
- Scheduled · Not logged
- Scheduled · Draft entry
- Flown · Confirmed entry
- Cancelled
- Proposed bid assignment

Avoid contradictory “Flown” and “Scheduled” labels without explanation.

For confirmed entries, offer “View logbook entry.”
For drafts, offer “Continue entry.”
For cancelled/proposed assignments, replace the normal “Log flight” CTA with an explicit review flow; allow recording a flight actually flown after resolving the discrepancy.

Deadheads should use a positioning/deadhead workflow rather than defaulting to operating-flight time. Reserve, off days, and other non-flight assignments should have appropriate actions.

Add a period-aware “Flights needing logbook entries” view. Future assignments must not count as missing actuals.

3. [x] Improve the schedule-to-logbook handoff
Preserve prefilled identity and blank actual times.
- Explain which fields are required to confirm an entry.
- Distinguish information needed for pay calculations from optional logbook detail.
- Show calculated block/air time and explicit UTC arrival dates for overnight flights.
- Never silently substitute scheduled times for actuals.
- Preserve the selected audit period and cutoff when users leave an audit to complete a logbook task.
- After saving, offer “Return to audit preparation” when appropriate.
- Protect against duplicate submissions.

4. [x] Reconcile imports with existing flight records
Inspect existing airport and flight-number normalization before adding new logic.

Detect possible matches across:
- IATA and ICAO airport representations
- Supported carrier aliases such as K4/CKS. User profile has carrier aliases.
- UTC dates, actual times, route, and tail

Use sufficient evidence; flight number alone is not unique. Preserve meaningful suffixes and avoid collapsing separate same-day segments.

Present candidates with differences and provenance. Let the pilot link an imported record to an existing schedule/entry or resolve a possible duplicate through the existing revision/history model.

Do not silently merge conflicting actual times or delete existing records.
Unresolved likely duplicates must be visible before totals are presented as ready.

5. [x] Add a resumable audit-preparation flow
Keep Pay audit under Reports, and add contextual links from Schedule and Logbook.

After selecting payroll month or exact dates and an actuals cutoff, show preparation first:

A. Profile and bid context
Fleet, position, relevant awards/line type, and other supported guarantee inputs.

B. Schedule coverage
Show imported coverage and gaps. Explain the difference between payroll dates and contract-month boundaries using the existing rules.

C. Flight actuals
Missing confirmed entries, drafts, unmatched imported flights, missing actual block evidence, and possible duplicates.

D. Non-flight facts
Relevant day-off, performed reserve, training, CBT, vacation, sick leave, one-in-seven, and duty-on-day-off statements; deadhead carrier category and required timing evidence.

E. Review supported results
Known totals, remaining conditions, unresolved inputs, and unsupported calculations.

Every task should show:
- What is missing
- Why it matters
- Which dates or records are affected
- A direct action to resolve it

Use statuses such as Needs input, Needs review, Complete, Not applicable, and Unsupported.

Compute completion from persisted evidence. Allow users to resume after navigation or reload.

Permit partial previews, clearly labeled. Do not imply a complete gross-pay audit is available merely because user-input tasks are finished.

6. [ ] Reduce repeated entry without inventing facts
Reuse supported existing evidence and suggest matches or statements for review.

Allow explicit bulk confirmation of selected dates/items with a shared source where appropriate. Show the selection and resulting changes before saving.

Do not infer:
- Flown actuals from planned times
- Performed reserve from planned reserve
- Scheduled days off from blank calendar days
- Zero credit from missing information
- Carrier category solely from a carrier code

Preserve existing contract rules. Any change to what qualifies as evidence must be supported by repository rules/documentation, not convenience.

7. [ ] Make audit results accurate and readable
Separate:
- Missing information the pilot can supply
- Conditional results
- Calculated results
- Features not implemented

Replace the stale “What is not calculated” section with accurate capability/status descriptions derived from the calculation state where practical.

Keep technical diagnostics out of the primary workflow.
Retain detailed daily tables, formulas, sources, and rule references as expandable details.

Keep unknown, zero, not applicable, and unsupported values distinct.
Never present known subtotals as complete payable totals.

Scope
Focus on workflow, corrections, reconciliation, and audit readiness.
Do not expand into biweekly take-home estimates or invent missing pay formulas.
Preserve existing credits, guarantees, premiums, per diem, banks, and gross-pay capability boundaries.

Verification
Use disposable fixtures, not edits to the user's existing records.
Cover:
- Repeated and partial roster imports
- Corrections/removal followed by reimport
- Confirmed logbook preservation after schedule changes
- Cancelled/proposed assignment actions
- IATA/ICAO possible duplicates with differing actuals
- Overnight UTC flights
- Draft versus confirmed entries
- Missing profile/award information
- Preparation progress surviving reload
- Returning from a task to the selected audit period
- Future assignments excluded from missing-actuals tasks
- Unsupported calculations never becoming “complete”
- Authorization and ownership for all new mutations

Run relevant automated checks and browser checks on desktop/mobile, light/dark, including keyboard access.

Deliver a reviewable implementation and summarize:
- What changed
- Tests run and results
- Remaining limitations
- Any pay-rule questions that need separate resolution