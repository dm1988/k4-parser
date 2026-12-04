# Pilot navigation

Organize the main navigation around **Plan → Fly → Review**. A pilot can open any available section directly. The labels describe what the pilot wants to do, and a flight can be reached from more than one section when the task calls for it. [Desktop and mobile navigation design](FEATURES_UI_UX.md#navigation)

## Destinations

| Section | Destination | What the pilot does there |
| --- | --- | --- |
| **Plan** | **Bidding** | Browse bid packages, compare lines and estimated pay, submit preferences, and see awards. Use the existing K4 Bids workspace. An accepted line or award can open the proposed schedule. |
| **Plan** | **Schedule** | See the current schedule, proposed assignments, and changes. Use **Import schedule** to open the existing Extract Schedule workflow. Reconcile roster updates and download calendar events here. |
| **Fly** | **Dispatch** | Open Flight Plan Brief, upload or reopen a release, review release revisions and operational details, and record a delay. Keep **Flight Plan Brief** as the name of the existing workspace. |
| **Fly** | **Logbook** | Record or confirm what was flown, amend entries, and import historical records. The pilot can log a flight from Dispatch or start with a manual entry. [Logbook plan](FEATURE_LOGBOOK.md) |
| **Review** | **Reports** | Open saved delay reports and see historical flight and simulator totals as they become available. Reports summarize and export records for the selected period. |
| **Review** | **Audits** | Investigate discrepancies with supporting evidence. Start with pay reconciliation when ready. A later logbook audit can surface inconsistent or incomplete entries and link to the relevant record for correction. |

## Navigation behavior

- Place **Search flights** in the signed-in navigation so pilots can look up flight numbers, airports, tails, and dates from any section. [Global flight search](FEATURE_GLOBAL_SEARCH.md)
- **Plan** opens **Schedule** by default, **Fly** opens **Dispatch**, and **Review** opens **Reports**. If the default is unavailable to a pilot, open the first available destination in that section. Hide sections with no available destinations.
- Use the same labels and order on desktop and mobile. Keep available destinations visible from within their section and make the current section and destination clear on bookmarked pages and when returning from a drill-down. Use route names to identify the section. Saved delay report routes currently live under the Flight Plan Brief URL prefix.
- Keep Profile, settings, help or support, and the authorized Admin Panel in the account or utility area.
- Offer handoffs where the pilot already has a flight in context. **Open brief** on a schedule leg goes to Dispatch. **Log flight** on a brief opens the matching Logbook draft. A report or audit item opens the source entry or report with its record and period in context. Editing stays in the workflow that owns the record.
- Keep pay estimates in **Plan → Bidding** and comparisons against actual credit or reported pay in **Review → Audits**. Capture a delay in **Fly → Dispatch** and reopen the saved report in **Review → Reports**. Keep calendar downloads in **Plan → Schedule** and a single-entry export available on the **Fly → Logbook** entry.

## Rollout

1. Group existing destinations under the new labels. **Bidding** uses `crew-bids.index`, **Schedule** uses the current dashboard and extractor entry points until the timeline is ready, **Dispatch** uses `flight-release.index` and its task routes, and **Reports** exposes the current `flight-delays.index` and report details. Keep each existing route and its authorization in place during the change. [Current navigation](../resources/views/layouts/navigation.blade.php), [Current routes](../routes/web.php)
2. Point **Schedule** at the persistent timeline once it supports the existing import and export workflows. Add **Logbook** when pilots can save and confirm entries. Introduce historical summaries in **Reports** and **Audits** as verified data and calculations become available. [Three-phase implementation](FEATURES_IMPLEMENTATION.md)
3. Verify desktop and mobile navigation with different feature permissions. Check that a saved delay report highlights **Review**, an active brief highlights **Fly**, and bookmarks and contextual links lead to the intended records. Verify that opening a destination directly enforces the same access rules as navigating to it through the menu.
