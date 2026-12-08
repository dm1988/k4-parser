# Pilot navigation

The signed-in Crew Compass header gives each available pilot workspace a direct link. Schedule comes first, followed by the brief and logbook, then bidding and reports. Plan, Fly, and Review are the names of the implementation phases. [Three-phase implementation](FEATURES_IMPLEMENTATION.md), [Desktop and mobile navigation design](FEATURES_UI_UX.md#navigation)

## Destinations

| Destination | Entry point | What the pilot does there |
| --- | --- | --- |
| **Schedule** | `schedule.index` or the Extract Schedule dashboard when the timeline is unavailable | Check assignments, import a roster, review changes, and download calendar events. |
| **Flight Brief** | `flight-release.index` | Open Flight Plan Brief, work with a release, record delays, and open saved releases from the brief. |
| **Logbook** | `logbook.index` | Record, confirm, and amend flights, or import LogTen history. [Logbook plan](FEATURE_LOGBOOK.md) |
| **Bids** | `crew-bids.index` | Browse bid packages, compare lines and estimated pay, submit preferences, and see awards. |
| **Reports** | `reports.flight-time`, or `flight-delays.index` when the logbook is unavailable | Review confirmed flight, simulator, and non-flying totals for a period, and open saved delay reports. |

## Navigation behavior

- Show available destinations in one row, inline with the header on desktop and directly below the brand and utilities at narrower widths. Use **Brief** as the compact label for Flight Brief.
- Keep the **Search flights** field in the header. Its permission follows the pilot schedule. Use the pilot's name and a chevron to open the menu for theme, profile, bid settings, Admin Panel, support, and sign-out.
- Mark the destination from the named route. Saved releases belong to Flight Brief, the flight time report and saved delay details belong to Reports, and entries and imports belong to Logbook. Reports shows a Flight time and Delay history tab row when both are available. The compact and desktop layouts use the same links and permission checks.
- Keep in-context handoffs. **Open brief** on a schedule leg opens the brief. **Log flight** from a release or schedule leg opens the matching Logbook entry. A report or audit finding links to the record that supports it. [Current navigation](../resources/views/layouts/navigation.blade.php), [Current routes](../routes/web.php)

## Rollout

The current links use the existing route names and permissions so bookmarks and direct access work the same way as menu links. Phase 3 can decide how to present additional reports and audits once those pages are ready. Check compact and desktop layouts with different feature permissions, including route highlighting on bookmarked pages. [Phase 3 implementation](FEATURES_IMPLEMENTATION.md#phase-3-review)
