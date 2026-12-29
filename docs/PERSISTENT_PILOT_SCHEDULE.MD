Improve the “My Schedule” feature in Crew Compass. Start with the Laravel/Livewire implementation behind `/schedule`, especially `App\Livewire\PilotSchedule`, the roster views, and the import reconciliation logic. Implement the changes below and verify them through the normal UI.

1. Make the roster trustworthy.
   - Investigate the duplicate-looking Dec 1 and Dec 7 1-in-7 entries and the matching FDR 1 / R1 windows on Dec 5 and Dec 7. Trace them to their import sources. Reconcile records only when the data establishes that they represent the same assignment. Preserve source history, distinct obligations, and user corrections.
   - Show the end date and duration for overnight or multi-day rest when the source provides enough information. Avoid presenting a 24-hour rest period as a same-day `22:00Z–22:00Z` entry.
   - Clarify the difference between an assignment’s source and its current status. A verified bid award can still be proposed in My Schedule. Make that distinction clear beside roster-confirmed assignments.

2. Keep the calendar and roster filters in sync.
   - Add a Cancelled filter. In the reviewed December fixture, the counts were All 25, Scheduled 16, Proposed bids 4, and Cancelled 5.
   - Apply the selected filter to calendar markers, day counts, accessible labels, and date links. A date must not link to a roster section hidden by the current filter. Use Dec 6, which had only a cancelled assignment, to verify this behavior.

3. Surface the next scheduled assignment and import freshness.
   - Add a compact “Next scheduled” summary near the top with route or activity, date, and planned UTC time. Derive it from the saved schedule and exclude proposed and cancelled entries.
   - Put the latest import timestamp and coverage status nearby. Make a partial import easy to recognize and provide a path to the existing import history.

4. Make duty/rest checks easier to act on.
   - When a check returns “Insufficient data,” lead with the missing inputs and show where to supply each input when supported. Keep the calculated gap, applicable rule, and evidence details available below.
   - Show progress on the assignment being checked. Prevent duplicate submissions and keep unrelated controls usable where possible. Preserve the existing duty/rest rules and handling of incomplete evidence.

5. Profile and improve performance.
   - The local Debugbar showed `/schedule` at 7.01 s, 9.89 s, and 10.4 s. The first two requests spent 3.39 s and 4.55 s in boot. The initial request recorded 15 SQL statements totaling 268 ms and 124 view events with no usable rendering duration. Opening duty/rest took 8.92 s, including 4.54 s of boot and 426 ms across 24 SQL statements, with 3 duplicates.
   - Compare repeat requests for `/schedule` and a simple authenticated route in the same environment. Repeat with Debugbar disabled. Measure roster rendering and duty/rest calculation separately to identify feature-specific costs, then fix the bottlenecks the measurements support. Report before-and-after timings with the environment and Debugbar state.

Verify the populated December roster, an empty month, filter and date-link behavior, overnight rest, and duty/rest with incomplete evidence. Check desktop and a narrow mobile viewport. Use existing tests and add targeted regression coverage for changed behavior. In the handoff, summarize the changes, verification, measured timings, and any import cases that remain ambiguous.