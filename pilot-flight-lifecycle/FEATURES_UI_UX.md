# Pilot flight lifecycle UI and UX

Keep the pilot workspaces in the existing Crew Compass interface. Phase 1 adds navigation, a schedule timeline, import review, and search. Fly and Review reuse those patterns as their records become available. [Three-phase implementation](FEATURES_IMPLEMENTATION.md), [Navigation](FEATURES_NAVIGATION.md)

## Existing visual language and components

| Area | Reuse in the refactor |
| --- | --- |
| App shell and theme | Use the signed-in Blade layout, Figtree, existing content widths and responsive gutters, and the current Light, Dark, and System selector. Use the existing Tailwind dark variants and theme initializer so the selected theme follows Livewire navigation. [App layout](../resources/views/layouts/app.blade.php), [Theme behavior](../resources/js/theme.js), [Stylesheet](../resources/css/app.css) |
| Surfaces and actions | Follow the current schedule and brief styles. Use Aviation Blue (`#1B365D`) for headings, selection, and structural emphasis, and Compass Gold (`#C5A059`) for the primary action and focus accents where the surrounding workflow uses it. Reuse rounded, bordered white and slate panels and their dark equivalents. Keep secondary actions quieter and give warning and error states explicit labels. [Brand palette](../.ai/guidelines/GUIDELINES.md#color-palette), [Schedule results](../resources/views/components/extract/result.blade.php), [Flight Plan Brief](../resources/views/livewire/flight-plan-brief.blade.php) |
| Flight presentation | Keep flight number, airport codes, tail, dates, and times in the existing monospaced treatment. Use the existing flight and event cards for the details they already support. Keep airport codes prominent and open optional airport information through the existing popover. [Flight card](../resources/views/components/extract/flight-card.blade.php), [Event card](../resources/views/components/extract/event-card.blade.php), [Airport popover](../resources/views/components/extract/flight-card/airport-popover.blade.php) |
| Forms and disclosure | Reuse Blade inputs and error messages, Livewire loading and validation, the current upload form, Alpine-powered disclosures, and the shared modal for short confirmations. Use the compact Crew Bids filter groups as the reference for filters. Keep full review workflows on their own pages. [Upload form](../resources/views/components/extract/form.blade.php), [Filter group](../resources/views/components/crew-bids/filter-group.blade.php), [Modal](../resources/views/components/modal.blade.php) |

Build with the existing Blade, Livewire, Alpine, and Tailwind patterns. Pass prepared view data into components so markup can focus on rendering, and keep import decisions and authorization on the server. Use Heroicons where an existing icon helps identify an action. Reserve explanatory text for decisions, state changes, and recovery actions. [Product and UI rules](../TODO.md#product-and-ui-rules)

## Phase 1 screens

### Navigation

Show **Schedule**, **Flight Brief**, **Logbook**, **Bids**, and **Reports** directly in the signed-in header when accessible. On narrower screens, move the destination links into a compact row beneath the brand, Search, and the user's name. The name and chevron open the menu. Keep the Search flights field in the header; on narrow screens its icon opens the field below the header. Use the named route to mark the active link on bookmarks and drill-downs. [Navigation layout](../resources/views/layouts/navigation.blade.php), [Destination rules](FEATURES_NAVIGATION.md#navigation-behavior)

### Bidding to schedule

Keep the bid cards and award view as the starting points. Offer **Add to schedule** on a selected line and **Import award** for a verified award. Show the period, fleet, and line in the review step before saving. Label a selected line **Proposed** and identify verified award evidence separately. After saving, open the same period in Schedule with the imported rows visible and one confirmation message. [Bid line card](../resources/views/components/crew-bids/line.blade.php), [Award view](../resources/views/livewire/crew-bid-awards.blade.php)

### Schedule timeline

- Start with an agenda grouped by day. Use a month selector based on the existing award calendar, with an easy return to the current month. Keep carry-in and carry-out assignments visible with their actual dates. On wide screens, put date controls and actions on one line when they fit. On narrow screens, stack the same controls and keep flights in a single column.
- Show flight number, route, departure and arrival, and assignment status in the compact row. Use **Proposed**, **Scheduled**, or **Cancelled** for lifecycle status. Show **Deadhead** separately when applicable. Report and release times belong on duty rows with their own labels. Expand a row for tail, source, changes, and authorized actions.
- Use UTC for the initial timed agenda, matching the award view. Label the basis in the header and show both dates on overnight segments. Preserve the source date for all-day reserve and date-only assignments. Use **Time unavailable** or **Tail unavailable** when those facts matter and are missing.
- Make **Import schedule** the main action for an empty period. For a saved schedule, keep import available in the header and show **Download calendar (.ics)** with the period it covers. Keep per-event downloads in the existing flight action pattern. [Award calendar](../resources/views/livewire/crew-bid-awards.blade.php), [Flight actions](../resources/views/components/extract/flight-card/dropdown.blade.php)

### Upload and reconcile

1. Start with the existing Extract Schedule upload surface and its current file validation, filename list, progress, and error handling. Distinguish upload, extraction, and preparation of the preview when those steps take time. Keep the current schedule visible or reachable throughout.
2. Open **Review schedule changes** when usable observations are ready. Summarize added, changed, removal candidates, and unresolved items using counts and text labels. Show the accepted value beside the proposed value on desktop, and stack **Current** then **Incoming** on mobile. Show only the changed fields first and disclose the source details on demand.
3. Keep a decision next to each unresolved observation. Offer the applicable actions to link to an existing leg, create a separate item, or defer the decision. Label omissions from partial uploads as incomplete coverage. An explicit removal decision shows the affected assignment and the source that supports it.
4. Use **Apply schedule changes** for the selected, resolved changes. Display filters affect the preview only. Show skipped files and unresolved rows separately from successfully applied changes. If the saved schedule changes during review, refresh the affected comparison before retrying and retain the pilot’s review context. [Extractor states](../resources/views/livewire/schedule-extractor.blade.php), [Reconciliation rules](FEATURES_END_TO_END.md#import-matching-and-reconciliation)

### Search flights

Keep the header search field compact. One term searches a flight number, airport code, tail, or date, and typing shows a short list of matches with **See all matches**; Enter opens the full page. On the full page, put the labeled Flight number, Departure, Destination, Tail number, Date, and Source filters in an **Advanced search** disclosure at every width. Show active filters as removable chips outside the disclosure, with **Clear all** when more than one is active.

Use compact result rows like Delay history. Lead with the matched flight number and route, then show the date basis, tail when known, and the matching source. Open the schedule leg in Phase 1. In later phases, use the same row with links to the matching saved release or Logbook record. Preserve search criteria and return position when a pilot comes back. [Existing history rows](../resources/views/flight-release/delay-history.blade.php), [Search behavior and matching](FEATURE_GLOBAL_SEARCH.md)

## Fly and Review handoffs

| Phase | UI pattern |
| --- | --- |
| **Fly** | Keep the Flight Plan Brief header and task navigation. Put **Save to timeline** near the current brief actions and show the selected release status by the flight identity. **Log flight** opens the linked draft in Logbook. Use the existing form patterns for actual times, reported duration, role, and landings. Keep prefilled schedule or release context visibly separate from actuals. Reuse the schedule import’s preview and decision layout for LogTen Pro, with accessible row details for conflicts. [Brief task navigation](../resources/views/components/flight-release/task-navigation-item.blade.php), [Logbook workflow](FEATURE_LOGBOOK.md#pilot-workflow) |
| **Review** | Extend the current history list/detail pattern. Show period and units by the totals. Keep Reports for confirmed summaries and Audits for findings with a rule, supporting evidence, and a link back to the source record. Show missing inputs in the finding so a pilot can see what is needed to resolve it. [Delay report history](../resources/views/flight-release/delay-history.blade.php), [Review rollout](FEATURES_IMPLEMENTATION.md#phase-3-review) |

## Interaction and acceptance

- Each view has one clear page title and a primary action appropriate to the user’s state. When a period is empty, offer an import. When filters return no matches, offer to clear or adjust them. When an action fails, show where to retry and keep the last saved or successfully extracted data accessible.
- Give interactive controls accessible names, visible focus in both themes, and touch targets consistent with the app’s larger controls. Use existing keyboard behavior for menus, disclosures, and dialogs. Verify Escape and focus return where an overlay opens. Announce loading outcomes and validation messages without repeating them on every keystroke. Communicate statuses with text as well as color.
- Check Phase 1 on desktop and a narrow mobile viewport in Light, Dark, and System modes. Verify long routes and tail numbers, missing values, overnight and all-day entries, partial imports, search result return behavior, and permission-aware navigation. Complete both the bid-to-schedule and roster-only paths through calendar download. Capture representative light and dark screens in the implementation review.
