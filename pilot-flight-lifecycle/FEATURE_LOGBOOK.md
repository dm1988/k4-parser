# Pilot logbook

The logbook is the pilot’s record of what they flew. A pilot can confirm a flight from the timeline, enter an independent flight, or bring in historical entries from LogTen Pro. The same logbook also preserves simulator and other supported non-flight entries, with separate totals. The proposed implementation branch is `feature/pilot-flight-lifecycle`. [Pilot workflow](FEATURE_BRIDGE.md), [Implementation plan](FEATURES_END_TO_END.md)

## Pilot workflow

Pilots open entries and imports from **Logbook**. Period reports and audits can link back to the entries that support them. [Pilot navigation](FEATURES_NAVIGATION.md), [Phase 2 delivery](FEATURES_IMPLEMENTATION.md#phase-2-fly)

1. **Log a timeline flight.** Prefill identity, route, and aircraft from the linked schedule or selected release, with each inferred detail labeled. The pilot can correct the actual route or aircraft and enter actual OUT, OFF, ON, and IN times or a reported block duration. Start with a draft. Confirmation makes the actual facts eligible for the **Flown** label on a linked operating leg.
2. **Add a manual entry.** Add a flight or simulator session with a date and the available details. Allow a historical flight with no flight number, tail, or timed schedule. A pilot can link it to an owned timeline leg later.
3. **Import a logbook.** Upload the LogTen Pro **Export Flights (Tab)** report, review a preview, and confirm the selected entries. Review records with missing or conflicting information separately. Show counts and totals before and after applying the import.
4. **Review and amend.** List entries by date with filters for kind, aircraft, and confirmation status. Show which facts were entered manually, copied for review, or imported. Show changes before confirmation, allow a private amendment note, and retain earlier revisions. Keep the last confirmed revision in reports while an amendment is a draft.
5. **Export.** Provide an authenticated CSV download of the selected confirmed entries. Preserve blank values and label date, time, and duration units clearly. Escape free text for spreadsheet use and let the pilot choose whether to include private crew fields. Inbound LogTen support is part of this feature. Validate a separate outbound format in the receiving product before advertising it.

## Data model

| Record | Proposed responsibility |
| --- | --- |
| `LogbookEntry` | Belongs to the pilot with an optional same-owner `PilotFlightLeg` link. One current entry per linked leg. Independent entries retain their own ID and can exist without schedule or release data. Store an entry kind, a date for reporting, and the current confirmed revision reference. Distinguish operating flights, simulator sessions, positioning/deadhead, and supported non-flying activity. Unknown kinds stay in review. |
| `LogbookEntryRevision` | A confirmed snapshot with author, confirmation time, source, previous revision, and amendment reason when applicable. Includes actual identity and endpoints, observed aircraft, OOOI, reported total and air time, logging categories, counts, and remarks. Retain the source flight date and time basis. Keep draft edits outside the immutable confirmation snapshots. |
| `LogbookImport` and `LogbookImportRow` | Track the owner, selected source logbook, file digest, parser version, selected time basis, preview state, and apply outcome. Rows carry logical record numbers and retain normalized evidence, review reasons, and any accepted entry or revision link. |
| `LogbookSourceRecord` | Records the association between a source entry and a logbook entry across multiple imports. Scope the opaque external key to the owner, source format, and selected source logbook. Store the normalized incoming data fingerprint and accepted revision reference to distinguish replay from a changed export. Include any interpretation settings that affect the normalized facts. |

### Flight facts and totals

- Keep scheduled and release estimates in their existing timeline domains. Actual OOOI uses UTC only after its date and time basis are established. Validate the order of known instants, allowing partial sequences. When a pilot logs only a duration, retain the reported value and leave actual clock fields unknown.
- Keep reported logbook total, OUT-to-IN block, and OFF-to-ON air time distinct. Derive durations from actual instants when available and show a discrepancy when a reported total differs. Preserve both. Store normalized durations as integer seconds and keep the original text and input unit in the import evidence. One hundredth of an hour is 36 seconds. Sum before rounding for display.
- Track PIC/SIC and other logging capacities separately from PF/PM, seat, selected crew names, and who made the landing. An explicit flag, a logged duration, and a crew assignment each retain their own meaning. Blank remains unknown. Keep actual and simulated instrument time, day and night takeoffs and landings, approaches, holds, training, and other supported categories separate. Category totals can overlap.
- Show flight and simulator totals separately. Positioning and other non-flying entries stay visible in their own categories. Only confirmed, applicable entries contribute to flight experience totals. Eligibility for currency and pay calculations needs a separate set of validated rules and evidence.

## Import from LogTen Pro

In LogTen, open **Reports → Exporters → Export Flights (Tab)**. The first version targets that tab-delimited text report. LogTen also offers a Dynamic export and separate reports for related records. Signatures, images, and some details stored on separate records are outside the flights export. [LogTen exporter reports](https://support.logten.com/en/articles/11661458-exporter-reports), [LogTen spreadsheet export](https://support.logten.com/en/articles/11632689-spreadsheet-export)

The supplied private example is `storage/app/private/logbook/Export Flights (Tab) - 2026-11-17 18-23-08.txt`. Structural inspection found 1,646 data records, 281 uniquely named headers after trimming whitespace, and 81 records with multiline remarks. The file is UTF-8 and uses `YYYY-MM-DD` dates, clock-only `HH:MM` timestamps, decimal duration values, and one unique `flight_key` per record. It contains simulator entries and rows with missing route, flight number, or actual times. Some logged totals differ from the apparent elapsed clock time. Treat this file as a private acceptance example of one exporter configuration.

### Field mapping

| LogTen headers after trimming | Target behavior |
| --- | --- |
| `flight_key`, `flight_leg`, `flight_legCount` | Use the opaque key for reconciliation within the selected source logbook. Retain the leg fields. An export indicating multiple legs for a single keyed entity needs explicit review until the importer can represent it. |
| `flight_flightDate`, `flight_flightNumber`, `flight_from`, `flight_to`, `flight_route` | Import the source date and optional identity and route values. Normalize for matching where unambiguous and retain the originals. Permit same-airport flights and missing route fields on appropriate entry kinds. |
| `aircraft_aircraftID`, `aircraftType_type`, `aircraftType_make`, `aircraftType_model`, `aircraftType_selectedCategory`, `aircraftType_selectedAircraftClass` | Preserve the observed values, including aircraft ID and type. Link a verified registry match when available. Simulator IDs and unknown registrations stay on the private entry. |
| `flight_actualDepartureTime`, `flight_takeoffTime`, `flight_landingTime`, `flight_actualArrivalTime` | Map to OUT, OFF, ON, and IN respectively, subject to the time-basis review below. Retain a reported clock when an instant cannot be determined. |
| `flight_scheduledDepartureTime`, `flight_scheduledArrivalTime`, `flight_scheduledTotalTime` | Keep the reported scheduled evidence for reconciliation. Apply any changes to a linked schedule through the schedule workflow. |
| `flight_totalTime`, `flight_duration`, `flight_type`, `flight_simulator`, `flight_ground` | Preserve reported logged total and air time separately. Use a supported entry type and consistent source evidence when classifying a row. For example, the supplied file uses type `3` for simulator rows. A row with only scheduled evidence stays in review. |
| `flight_pic`, `flight_sic`, `flight_night`, `flight_crossCountry`, `flight_actualInstrument`, `flight_simulatedInstrument`, `flight_dualReceived`, `flight_dualGiven` | Import each supported duration independently. Use the sample’s decimal-hour format in this importer profile. Preserve explicit zero and blank separately. |
| `flight_pilotFlyingCapacity`, `flight_picCapacity`, `flight_sicCapacity`, `flight_landingCapacity`, `flight_dayLandings`, `flight_nightLandings`, `flight_dayTakeoffs`, `flight_nightTakeoffs`, `flight_selectedApproach1` through `flight_selectedApproach10`, `flight_holds` | Import recognized Boolean flags, whole counts, and approach labels as separate fields. Leave PM unknown when the source does not identify it. Keep approach labels intact until there is a verified mapping. |
| `flight_remarks`, `flight_selectedCrew*`, populated custom or other unmapped fields | Preserve remarks and recognized crew roles privately. Retain needed unmapped values in encrypted import evidence and show which fields were retained without contributing to totals. Apply deliberate retention and export rules for crew, passengers, and other private fields. |

Coradine’s field reference describes its field names and entry types, including `flight_duration` as air time. Use the supplied export to verify the spreadsheet layout and time formats. [Coradine flight attributes](https://github.com/Coradine/logten-api#flight-attributes)

### Parse and preview

- Stream tab-separated records with a quote-aware reader. Handle optional UTF-8 BOM, LF or CRLF, quoted tabs, quotes, trailing blanks, and multiline remarks. Trim header whitespace only, map by column name, and reject duplicate normalized headers. Require a recognizable header set and a date column. Report missing optional columns and unknown populated fields. Validate each logical record’s width and values without shifting fields or exposing raw private rows in errors.
- Ask the pilot to confirm the export’s clock basis before generating UTC instants. Initially support UTC and one explicitly chosen IANA time zone for the file. Preserve and label raw clocks when the basis is unknown or station-local conversion is unavailable. Apply a date rollover only when the time basis and other evidence support one interpretation. Ambiguous midnight, date-line, or daylight-saving cases stay reviewable. A date-only or duration-only entry can be confirmed without inventing an OOOI instant.
- Show a read-only preview with proposed adds, likely matches, applied duplicates, changed source records, unsupported or incomplete rows, and per-category totals for the selection. Show row numbers and actionable reasons. Preserve valid rows when a row-level error occurs. Stop confirmation when a file-level parsing error makes record boundaries uncertain.

### Apply and reconcile

1. **Retry the same file safely.** Scope the file digest to the owner and selected source logbook. Record previews and apply outcomes for each logical row. Resume remaining eligible rows on retry. Changing interpretation settings after an apply creates a new review of affected rows.
2. **Recognize overlapping exports.** A known `flight_key` with unchanged data returns the prior result. A known key with changed data presents a field diff and requires an explicit amendment to update a confirmed record. Preserve earlier values and skip blank incoming fields by default. Repeated contradictory rows for one key stay pending.
3. **Match independent records.** For an unseen or missing key, suggest owned entries or legs using the date basis, available flight number, route, aircraft, and actual times or duration. Matching must account for same-day repeats and incomplete data. The pilot can link, amend, create a separate entry, or defer. A keyless row can be safely replayed within the same file using its row position. Similar rows from different files need review.
4. **Commit selected rows.** Accept eligible new historical entries through the same confirmation action as manual entries, with the importing pilot and file evidence recorded. A linked flight keeps its existing leg identity. Other new entries stay independent. Use an owner-scoped transaction for each bounded write batch, with unique constraints on source identities and revision checks at apply time. Show which batches finished and make interrupted work resumable.

## Laravel boundaries and acceptance

Use the existing Livewire upload and validation patterns, a private storage disk with cleanup, Eloquent relationships and casts, and focused actions for confirming and amending. Keep parsing and preview generation outside write transactions. Scope reads, job lookups, writes, and downloads through logbook policies. Encrypt sensitive evidence and remarks, keep personal payloads out of logs, and delete the temporary source file after apply, discard, or expiry. Any queued work receives owner and import IDs. Retain only the normalized evidence and revision history needed for audit and remove the owner’s copies through account deletion. [Existing revision checks](../app/Actions/FlightPlan/SaveFlightDelay.php), [Laravel transactions](https://laravel.com/docs/13.x/database#database-transactions)

The implementation is ready when focused tests verify the following.

- A pilot can create, confirm, amend, and export a manual or linked flight. An amendment draft leaves the previous confirmed revision in totals and exports. Cross-user reads, edits, uploads, and downloads are denied.
- A small synthetic TSV reproduces header whitespace, decimal durations, multiline and quoted fields, partial clocks, explicit zero, simulator and positioning rows, missing identity, and unknown fields. The import preview accounts for every logical record and discloses what it could preserve or apply.
- Exact and overlapping imports, changed and missing source keys, same-day repeats, UTC rollover and ambiguous local times, stale previews, and interrupted writes preserve prior data and produce the expected counts. Exercise unique constraints and concurrent apply on SQLite and MySQL.
- An authorized local check against the private example reconciles 1,646 input records to preview outcomes, compares supported source totals with imported totals at their original precision, and accounts for conflicts, excluded categories, and unresolved clocks. Commit synthetic fixtures only.
