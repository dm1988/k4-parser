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


------

# Speed up the Schedule page

Improve load and interaction speed on `/schedule` (Laravel 13.x, PHP 8.4, Livewire, Alpine, SQLite). The measurements below came from the browser and Laravel Debugbar, without access to the code. Treat the causes as hypotheses and confirm them in the code before changing anything.

## Measurements (local, `/schedule?month=2026-12`, 34 roster entries)

| | Page load | Open one "View details" | Close it |
|---|---|---|---|
| Total | 13.16 s | 4.65 s | 6.36 s |
| Booting | 4.70 s | 0.21 s | not read |
| Queries | 16 / 606 ms | 22 / 582 ms | 18 / time not read |
| Response | 445 KB, uncompressed | 353 KB | not read |

- These are single samples. Four page loads ranged from 3.3 to 13.2 s.
- `/up` took 5.2 s at first, then 0.5–1.0 s, so much of the delay is outside this page.
- No N+1 seen; 49 models load. Simple primary-key lookups still take 7–26 ms.
- Session read plus write takes about 245–265 ms per request (database driver on SQLite).
- The 34 roster rows are about 226 KB of HTML. Inline SVGs in `<main>` are about 60 KB.
- Debugbar lists only events as cached.
- The app appears to run in Docker on a Mac (`/var/www/html`, client IP 172.19.0.1).

## Relevant code
- `App\Livewire\PilotSchedule` (queries near lines 337–374 and 414; `toggleEventDetails()`)
- `livewire/pilot-schedule.blade.php`
- `App\Livewire\ScheduleExtractor` (import form, nested in the page)
- `schedule/company-settings.blade.php`
- `SavedEventCard`, `NextScheduledAssignment`, `ScheduleEvidence`

## Step 1: Investigate, then stop
Do not edit anything yet. Report:
1. Whether Xdebug is loaded and its mode, and whether OPcache is enabled for the web server's PHP (not only the CLI).
2. How the project is mounted, and whether `vendor`, `storage/framework` and the SQLite file are on a shared Mac folder.
3. Which web server handles requests.
4. The installed Livewire version, and whether it supports islands.
5. Why `toggleEventDetails()` re-renders the full month.
6. Repeated timings for `/up` and `/schedule`, with Debugbar on and off. Discard the first request and give the median of at least 5.

Then give me a short plan and wait for my approval.

### Step 1 findings (2026-12-29)

Investigated at commit `3fdac4b`. No application code was changed. Requests ran against a temporary copy of the database.

1. **Xdebug and OPcache.** Xdebug 3.5.3 is loaded, but `XDEBUG_MODE=off` leaves no mode active. OPcache is enabled for web requests: a probe under the same `cli-server` PHP mode reported it on, with timestamps rechecked every 2 seconds and JIT off. `opcache.enable_cli` is off, which affects only Artisan and other CLI commands.
2. **Mounts.** The app runs in Colima (QEMU, 2 CPUs, 6 GiB). The whole project is one `sshfs` mount of the Mac folder at `/var/www/html`. `vendor`, `storage/framework` and `database/database.sqlite` are all on it. SQLite uses the `delete` journal mode, and sessions and cache are both stored in that same file.
3. **Web server.** `php artisan serve`, which is PHP's built-in server with several worker processes. There is no Nginx, PHP-FPM or Octane, and responses are not compressed.
4. **Livewire.** v4.4.8, which supports islands (`@island`). The project does not use any yet.
5. **Why `toggleEventDetails()` re-renders the month.** It only changes `$expandedEvent`, a property of the page component. Livewire then runs the component's full `render()`, which repeats the month, next-assignment, policy, pending and import queries and returns the whole view. Closing does the same, without the details lookup.
6. **Timings.** Median of 5, first request discarded, one request at a time, with no other test suite running:

| Request | Debugbar on | Debugbar off | Debugbar off, code and database on container disk |
|---|---|---|---|
| `/up` | 267 ms, 15 KB | 198 ms, 2 KB | 126 ms |
| `/schedule?month=2026-12` | 2,809 ms, 442 KB | 1,515 ms, 352 KB | 511 ms |
| Open details, K4 flight | over 50 s for the run, no median | 2,352 ms, 352 KB | 320 ms |
| Close details | over 50 s for the run, no median | 1,682 ms, 329 KB | 227 ms |

First requests after a pause are far slower: `/up` took up to 12 s. Moving only the SQLite file to container disk did not help (`/schedule` 1,911 ms, within the normal variation), so the shared code folder matters more than the database location.

**Extra cause found: about 12 s when opening a flight from another airline without a tail number.** Its tracker link reads `airlines.dat` with `fgetcsv()` and no escape argument. PHP 8.4 raises a deprecation for each of the 6,162 rows and Laravel handles every one. With the argument, the same read takes 63 ms instead of 12,556 ms. The slowdown repeats on every such request.

**Debugbar accounts for about 90 KB of the original 445 KB page.** Compare later page sizes with 352 KB, Debugbar off.

Where the 352 KB goes:

| Part | Size |
|---|---|
| 34 roster rows | 241 KB |
| Schedule tools (import form and company settings) | 12 KB |
| Rest of `<main>` | 65 KB |
| Outside `<main>` | 34 KB |

Within the rows, `class` attributes take 63 KB, whitespace 56 KB, SVGs 49 KB, Livewire, Alpine, ARIA and title attributes 41 KB, and HTML comments 18 KB. These categories can overlap.

### Plan (approved 2026-12-29)

One commit per item, in the Step 2 order, after a separate fix for the `airlines.dat` read:

1. **Isolate details.** Mount one small child component for the whole page, not one per row. Its method checks the gate and the owner, then returns only the requested entry's details. Alpine opens, closes and keeps the result, and discards it when the entry changes. This looks a better fit than islands, which would need one per row.
2. **Loading feedback.** Alpine shows a loading state on click and keeps `aria-expanded` correct.
3. **Defer secondary sections.** Load the import form and company settings when first opened. This saves at most about 12 KB of HTML, plus their setup work and the policy query.
4. **Reduce row HTML.** Use an SVG sprite, shorten repeated classes and whitespace, and render edit, remove and duty-check UI on demand. Rows are the largest share of the page.
5. **Trim queries.** Skip the pending list when its count is 0. Do not put the policy lookup in the app cache: the cache is in the same SQLite file, so it would swap one query for another. Deferring company settings removes the lookup from page load instead.

For a separate decision, not part of this plan: moving the code and `vendor` off `sshfs`, which cut `/schedule` from 1,515 ms to 511 ms in the test above, and using Redis for sessions. Redis already runs in the project's Compose file; its benefit has not been measured.

### Results (2026-12-29)

Six commits, `6dc04c3` to `7c3fac8`. Same method as Step 1, Debugbar off unless stated. Median of 5, or of 12 for the new page load on the Mac folder.

| | Before | After |
|---|---|---|
| Page HTML | 352 KB (442 KB with Debugbar) | 258 KB (337 KB with Debugbar) |
| Open details: response | 352 KB | 23 KB |
| Open details, K4 flight: Mac folder / container disk | 2,352 / 320 ms | 689 / 88 ms |
| Open details, other airline without a tail: Mac folder / container disk | about 14–16 s (3 samples) / 1,496 ms | 1,475 / 141 ms |
| Close details | 1,682 ms, 329 KB | no request |
| Page load: container disk | 511 ms | 232 ms |
| Page load: Mac folder | 1,515 ms (1,087–1,938) | 1,968 ms (1,289–5,427) |

**Page load on the shared Mac folder did not measurably improve.** Its timings vary too much between runs to show the gain seen on container disk.

Not verified:

- Old and new code timed back to back in one session. The before and after figures come from separate runs.
- Uploading a roster through the deferred import form in a browser. The form was checked to load, and automated tests cover the upload.
- The details error message in a browser.

## Step 2: App changes, in this order
1. **Isolate "View details".** Opening a panel should load only that entry's details, without re-querying or re-sending the month. Use a child component or a Livewire island, whichever suits the installed version. Close in Alpine with no server request, and reopen without refetching unless the entry has changed. Avoid mounting 34 heavy child components on page load.
2. **Show immediate loading feedback** on "View details". The button is disabled during the request, but nothing visibly changes. Keep `aria-expanded` correct.
3. **Defer secondary sections.** Load the import form and company settings only when needed.
4. **Reduce row HTML.** Reuse icons (e.g. an SVG sprite) and render edit, remove and duty-check UI on demand.
5. **Trim queries.** Skip the pending-observations list when its count is 0. Cache the company policy lookup, and invalidate it when settings change.

## Propose only; do not apply without my approval
- Docker, volume, PHP ini or `.env` changes, including moving the SQLite file. Any database move needs a backup step first.
- Changing the session driver. Suggest Redis only if the project already uses it.
- Production steps: `php artisan optimize` on deploy, and gzip or Brotli. Do not cache config or routes locally.

### Result: code and `vendor` run from a synced Docker volume (2026-12-29)

Approved together with a sync tool for local development, and committed as `1e46c80`. It goes further than the proposal below: the code moves too, and [Mutagen](https://mutagen.io) keeps the volume and the Mac folder in step in both directions. `compose.yaml` is unchanged.

| `/schedule?month=2026-12`, Debugbar off | Median |
|---|---|
| Everything on the Mac folder | 1,716 ms |
| Code and `vendor` in the volume, with the monthly summary added | 678 ms (640–864, 12 samples) |

- **Daily use:** `bash docker/k4-colima.sh start`, `stop` and `status`. Edits reach the other side in about 1–4 seconds. If both sides change a file, the Mac's version wins.
- **Composer:** run it through Sail only. Its changes sync back, so there is one `vendor` to maintain.
- **Still on the Mac folder:** `database`, `storage`, `.git`, `.worktrees` and `node_modules`.
- **Do not recreate the `k4-parser_sail-code` volume by hand.** In a test on a throwaway folder, Mutagen read an emptied volume as deletions and deleted the Mac's copies. Only the start script creates the volume, after ending the old sync session. `down -v` does not delete it, and the container does not start on an empty one.
- **On hold:** moving the SQLite file. In a trial it cut the page from 914 ms to 487 ms. It needs a backup and separate approval.

### Original proposal: move only `vendor` off the shared Mac folder (superseded)

**Recommendation:** keep the code on the Mac and put only `vendor` in a Docker volume. It cuts the page load by about 45% and changes one Compose file.

`/schedule?month=2026-12`, current code, Debugbar off, database on container disk in every setup. Four temporary containers, timed in rotation, 12 samples each:

| Setup | Median | Range |
|---|---|---|
| Today: everything on the Mac folder | 1,716 ms | 1,189–2,368 ms |
| **`vendor` in a volume** | **946 ms** | 900–1,142 ms |
| `vendor` and compiled views in volumes | 1,036 ms | 905–1,258 ms |
| All code on container disk | 231 ms | 202–278 ms |

Moving compiled views as well gave no gain. All code on container disk is fastest, but edits made on the Mac would need a sync tool such as Mutagen, which is not installed. Colima's faster `virtiofs` mount needs macOS 13; this Mac runs 12.7.6.

**Change, in `compose.colima.yaml` only:**

```yaml
services:
    laravel.test:
        volumes:
            - 'sail-vendor:/var/www/html/vendor'
volumes:
    sail-vendor:
        driver: local
```

**Steps**

1. Create the volume and copy the current `vendor` into it, owned by the `sail` user.
2. Run `bash docker/k4-colima.sh start`, which recreates only the app container. Expect a short interruption.
3. Check the site, `artisan`, `composer install` and a few tests, then repeat the timing.

**What changes day to day**

- Keep the Mac's `vendor` folder. `vendor/bin/sail`, the Boost MCP server and the editor use it.
- The two copies are then separate. After a dependency change, run Composer both through Sail and on the Mac, or the editor and the app can disagree.

**Risk and rollback.** Application data is not involved: the SQLite file stays in the project, and the MySQL and Redis volumes are untouched. To undo it, remove those lines and run the start script again. The Mac's `vendor` is still there.

## Must not change
- Schedule data, import logic, or how UTC times are displayed.
- Calendar and roster filters. They already run in the browser and work correctly.
- Authorization. Any new component or endpoint must keep the `use-pilot-schedule` gate and limit records to the signed-in user, including when an entry ID is tampered with.
- Editing, removing, the duty and rest check, and `.ics` downloads must still work.

## Done when
- Opening details no longer re-runs the month queries, and its response is a small fraction of 353 KB.
- Closing details sends no request.
- Loading feedback appears immediately on click.
- `/schedule` HTML is clearly smaller than 445 KB.
- Tests cover opening details, refusing another user's entry, and showing fresh details after an edit.
- The existing test suite passes.

Follow the project's conventions and keep each change in a separate, reviewable commit. Finish with a before/after table using the same measurement method, and list anything you could not verify.

---------


# Add a compact monthly summary to the Schedule page

Add a small stats row to `/schedule` (Laravel, Livewire, Alpine), between the "Next scheduled / Latest import" card and the calendar. It is for planning only, not a legality check.

## Step 1: Investigate and report before editing
1. How `App\Livewire\PilotSchedule` loads the month, and which fields identify operating flights, deadheads, reserve, layovers and 1-in-7 rests.
2. How imports record the dates they cover ("Complete for its dates" vs "Partial").
3. The Dec 29, 2026 HKG layover. It showed 20:33Z–Dec 30 20:30Z (23h 57m), then 20:50Z (23h 40m) with no new import, while its details still show "Layover duration 23:57". Find out whether this is intended code, a data change, or a side effect of `checkSchedule()`, which should be read-only.
4. CKS 242's details show duty times, but its duty check says "Duty report and release" is missing. Explain why.

Report 3 and 4 only; do not fix them in this task. Then give a short plan and wait for my approval.

### Step 1 findings (2026-12-29)

Checked against a copy of the database. No code or data was changed.

1. **How the month loads.** `render()` loads the pilot's flights and activities whose `service_date` is in the month, except duplicates. An entry that started last month and runs into this one is not loaded.

| Item | Identified by |
|---|---|
| Operating flight, deadhead | `pilot_flight_legs.participation` = `operating`, `deadhead`. `ground_transfer` is a third value and counts as neither |
| Reserve, layover, 1-in-7 | `schedule_activities.kind` = `reserve`, `layover`, `1in7` |
| Scheduled | `disposition` = `scheduled` on both tables |

2. **Import dates.** Each import stores `coverage_starts_on`, `coverage_ends_on` and `completeness`. The dates run from its first to its last entry. A roster is "Complete for its dates" only if it was declared complete at import, every file was read, and nothing was left out or in conflict. Two imports are saved: #10, complete, Nov 30 – Jan 4; and #11, partial, Dec 29 – Jan 1.

3. **Dec 29 HKG layover: a one-off data edit, not `checkSchedule()`.**
    - Import #11 moved the arrival of CKS 242 to 20:50Z. The layover kept its 20:33Z start from import #10.
    - Commit `3fdac4b` makes later imports and corrections move such a layover. It does not fix saved rows, so at 04:20Z on Dec 29 another Claude session updated this row directly, 22 seconds after that commit.
    - That edit did not add a history entry, so the page cannot show why the time changed.
    - The same commit hides an imported layover duration that no longer matches the start, so the details now show 23:40 instead of 23:57.
    - `checkSchedule()` is not fully read-only. Submitting the form saves the entered answers in `compliance_overrides`. It never changes schedule times, and nothing was saved on this layover.

4. **CKS 242 duty times.** The details show the report and release printed on the roster (`Dec 29 23:50` and `Dec 30 05:20` local), which are saved as text on the flight's import record. The duty check uses only a separate saved duty period linked to the flight, or times typed into the check. This flight has neither, so it reports "Duty report and release" as missing. No duty periods are saved from November to January, so every flight in those months is affected.

The current roster matches every expected value listed below, including 58:00 completed and 14:00 remaining.

### Plan (approved 2026-12-29)

1. **Calculation.** A new `MonthSummary` class in `app/Services/PilotSchedule`, working in integer minutes from the loaded records, with its own tests.
2. **Queries.** Widen the two month queries to include entries that run in from the previous month; the roster and its counts still show only this month's entries. Add one query for import coverage.
3. **Coverage.** Count only complete roster imports. Bid lines and awards do not confirm a day off, and a later partial import does not cancel earlier complete coverage.
4. **Entries without times.** An all-day entry makes its day assigned but is left out of the time totals and counted as left out.
5. **Display.** A `<dl>` partial between the summary card and the calendar, checked at 823 px and phone width in light and dark themes.

With today's imports, November has coverage only for Nov 30 and January only for Jan 1–4. The rest of those months will show "No data", with a note that totals may be incomplete.

### Results (2026-12-29)

- Every value in "Expected values" matches a copy of the real roster, including 58:00 completed and 14:00 remaining.
- It adds one query, for import coverage. Changing the roster filter leaves the summary unchanged and sends no request.
- No cut-off text or sideways scrolling at 823, 375 and 320 px. Light and dark themes were checked at 823 and 375 px.
- An entry without usable times is counted but adds no time, and the card says how many were left out.

## Metrics
| Metric | Definition |
|---|---|
| Scheduled flight time | Planned departure to arrival for operating flights, with count. Exclude deadheads. For the current month, also show completed and remaining. |
| Deadhead | Planned time and count, shown separately |
| Reserve | Planned time and count of entries the roster labels Reserve |
| Unassigned days | UTC dates with no entry overlapping them, only within dates covered by a complete import |
| Layovers | Count, plus shortest and longest with airport |

## Rules
- Count each timed entry in the month it starts, matching the roster. Do not split it at midnight or month end.
- For unassigned days, include entries that started in the previous month and run into this one.
- Dates outside import coverage are "No data", never unassigned.
- Include only "Scheduled" entries. Exclude proposed bids, cancelled, removed and duplicate entries.
- A flight is completed once its planned arrival has passed. If one is in the air, count its whole time as remaining.
- Never add layovers and 1-in-7 rests together; they overlap.
- If an entry has no usable time, leave it out of the total and say how many were left out. Do not guess.
- Work in integer minutes and display `H:MM`.
- The totals describe the whole month and do not change with the roster filters.

## Do not add
- Legal limits, hours remaining, pass/fail colors, or 7-day, 30-day or yearly totals. History is incomplete, and the duty and rest check owns those rules.
- Charts, pay estimates, or a separate dashboard.

## Display
- Title: "Month at a glance". Note: "Planned times, UTC. Not a duty or rest check."
- Lead with scheduled flight time and make the others quieter. Follow the page's existing styles.
- It must fit at 823 px and on phones without cut-off text, and work in light and dark themes. Use semantic markup such as `<dl>`.
- If the import coverage is incomplete, say the totals may be incomplete.
- Show a simple empty state for months with no entries.

## Performance
- Put the calculation in its own tested class, not in Blade.
- Reuse the month's loaded records. Add at most one query, only if it is needed for entries carried over from the previous month or import coverage.
- Add no polling and no extra Livewire request.

## Expected values from my current roster
| | Nov 2026 | Dec 2026 | Jan 2027 |
|---|---|---|---|
| Operating flights | 2 / 11:58 | 8 / 72:00 | 3 / 27:25 |
| Deadhead | 0 | 3 / 11:03 | 0 |
| Reserve | 0 | 7 / 42:35 | 0 |
| Layovers | 1 | 14 | 2 |

- December unassigned days: 13 (Dec 13–25). Dec 8 is not unassigned, because a layover and a 1-in-7 rest cover it.
- December layovers: shortest 9:38 (LAX), longest 39:55 (ANC).
- With the clock set to 2026-12-29 04:21Z: 58:00 completed, 14:00 remaining.

If the real data gives different values, explain why. Do not adjust the logic just to match.

## Tests
Cover each metric, deadhead exclusion, flights crossing midnight and month end, a layover carried in from the previous month, overlapping 1-in-7 rests, excluded statuses, missing times, dates outside import coverage, an empty month, and keeping each user's data separate. Freeze the clock for completed and remaining time. The existing test suite must pass.