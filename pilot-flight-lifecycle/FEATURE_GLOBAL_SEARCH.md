# Global flight search

Give pilots one place to find their flights across **Schedule**, **Flight Brief**, and **Logbook**. A pilot can find a scheduled leg, reopen a saved release, or inspect a confirmed logbook entry using the information they remember. [Pilot navigation](FEATURES_NAVIGATION.md), [Timeline implementation](FEATURES_END_TO_END.md)

## Search experience

Add a **Search flights** field to the signed-in navigation: always visible on desktop, opened from a search icon on mobile. One term searches a flight number, airport code, or tail number, and a date or date range can also start a search on its own. While typing, the field shows a short list of matches with a link to see all of them; Enter opens the full results page. The full page shows active filters as removable chips and offers **Advanced search** for the combinable filters below, open when no search has run, when nothing matched, or when an advanced filter is in use. It supports keyboard navigation and restores the criteria when returning from a result. [Search layout](FEATURES_UI_UX.md#search-flights)

| Filter | Matching rule |
| --- | --- |
| **Flight number** | Accept a full designator or an exact bare number, such as `K4 255-2`, `K4255-2`, or `255`. Normalize case and separator whitespace in unambiguous formats. Preserve the operating carrier and any suffix. A bare number can return multiple carriers and suffixes. Use carrier aliases and zero-padding equivalence only when supported by known source rules. Show the original designator in the result. |
| **Departure** | Match the origin airport. Accept IATA or ICAO codes. Use known aliases when they resolve to the same airport, and retain exact source-code matches when alias data is unavailable. |
| **Destination** | Match the arrival airport under the same rules. When both endpoints are supplied, match that direction. A quick search for a single airport can match either endpoint and label which one matched. |
| **Tail number** | Match the observed aircraft registration case-insensitively. Normalize spacing and registration punctuation only where equivalent. Use the tail recorded on the matched schedule, saved release, or confirmed logbook record. Show the source and distinguish a release assignment from the aircraft actually flown. |
| **Date** | Accept a single date or an inclusive range. Default to **Recorded flight date**, with the date basis labeled in the results. Use the source’s scheduled, release, or actual service date as applicable, including date-only logbook records. Where a source has a departure instant but lacks a service date, derive the departure date using a known station time zone, or label a UTC fallback. Offer **UTC departure date** for known instants and query from the start of the first UTC day up to the start of the day after the range ends. |
| **Source** | Search all available sources by default. Allow **Schedule**, **Dispatch**, or **Logbook** to narrow the match basis. |

Apply all entered filters to the same source record. A flight that was rerouted or changed aircraft can match its roster, release, or as-flown details independently. For example, a release may match a tail and route while the logbook matches a different tail or destination for the same leg. Each hit shows which source matched. A combined search for the first tail and only the second source’s destination yields a match only if an eligible record contains both.

To find a particular leg, enter `ANC` as Departure, `YHM` as Destination, and `2026-12-03` as the recorded flight date. To see where an aircraft was assigned or flown over a month, enter its tail and a date range, then use the Source filter to switch between saved releases and confirmed logbook entries.

## Searchable records and results

| Workflow | Searchable facts and destination |
| --- | --- |
| **Schedule** | Use the current proposed or accepted scheduled legs. Include flight deadheads and label them. Open the pilot’s timeline leg and show planned dates and times. |
| **Flight Brief** | Use owner-saved release snapshots and known identifiers. Open the matching saved revision and label its status. If a superseded revision matched a prior tail or route, show that revision as the reason for the match. |
| **Logbook** | Use the current confirmed revision of linked and standalone flights, including confirmed LogTen imports. Open the entry with the matched actual or recorded facts. |
| **Delay Reports / future Audits** | Provide links to accessible saved delay reports and audit findings where they are associated with a matching record. Open the report or audit from the matching record. |

Show one result per proven linked leg, with links to the available records. Show independently saved flights or releases as separate results until they are linked. Matching a route, flight number, and date is insufficient to merge two records. Display the matched flight number, route, departure date and its basis, departure time when known, tail when recorded, and source or status. Keep the matched details visible even when the linked leg shows newer facts. Sort exact identifier matches ahead of suggestions, then by the matching date newest first with a stable record-ID tie-breaker.

The first version covers durable owner-scoped flight records. Candidate bid lines stay searchable within Bidding. The existing fleet/admin event list remains in its own interface. Temporary extractor previews, unsaved briefs, pending imports, and drafts stay in their source workflows. Search coverage expands as each durable workflow is added. [Current storage](FEATURE_BRIDGE.md#what-the-app-stores-today)

## Laravel implementation and rollout

Search follows the delivery of its source records across Plan, Fly, and Review. [Three-phase implementation](FEATURES_IMPLEMENTATION.md)

1. **Start with the schedule read path.** Add a focused search query in the existing Laravel application. Validate filter formats and date order at the request boundary. Apply owner and feature scopes to each source before matching, grouping, counting, or paging. Use the same authorization for suggestions, results, related links, and opening a result. Generate result links through the owning workflow’s named routes.
2. **Reuse normalized facts.** Search the indexed identifier columns on durable records. Use existing airport and airline identity rules when recording or selecting verified aliases. Perform no remote lookup per keystroke. Keep private payloads in their existing encrypted storage and retrieve only the fields the result needs. The current `FlightPlanResultStore` has one replaceable encrypted result per user, so historical release search starts with the durable revision model. [Airport resolution](../app/Services/Schedule/AirportResolver.php), [Current brief storage](../app/Services/Infrastructure/FlightPlanResultStore.php)
3. **Expand to saved releases and logbook.** Return a common result shape with the matched source, identity, facts, and authorized destinations. Group by stable leg identity before full-result pagination, and give unmatched records their own stable IDs. Show each matching revision under that flight. Keep source scopes narrow and bound suggestion counts. Reuse the application’s SQLite and MySQL connections. Measure representative query plans before adding owner-first indexes for flight number, tail, directional airport pairs, or dates.
4. **Expose Review links when available.** Add links to reports and audits that have proven associations. Apply their permissions independently, including when a flight group contains other records the pilot can see. Keep raw query terms and private result details out of application telemetry.

## Acceptance

- Flight number searches handle carrier and suffix variants as specified. Departure and destination filters are directional, and known airport aliases and exact original codes both work.
- A tail swap, reroute, or schedule change shows the matching source. Combined filters avoid matches assembled from unrelated revisions, and linked results appear once across pages. Repeated flights and unlinked records remain distinct.
- Single-date and date-range searches cover both endpoints. Test source-local dates, overnight flights, UTC date boundaries, and a confirmed LogTen entry with a date and no departure instant. Date searches use flight dates consistently during report drill-downs.
- Users can reach Search from desktop and mobile, refine an empty result, and return from a source record with the original criteria. Disabled features and records outside the pilot’s ownership are absent from suggestions, results, and related links. Existing detail routes still enforce their authorization.
- Focused PHPUnit coverage exercises normalized filters, result grouping and ordering, permission boundaries, and stale or removed records. Check common query plans on SQLite and MySQL using representative flight history before rollout.
