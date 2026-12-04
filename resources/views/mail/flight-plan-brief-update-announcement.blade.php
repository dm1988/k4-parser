<x-mail::message>
# Faster scanned pages, and delay reports that build as you go

Hi {{ filled($recipientName) ? \Illuminate\Support\Str::before($recipientName, ' ') : 'there' }},

Flight Plan Brief now reads your release faster, and it can write up a delay as it happens.

### What's new

- **Faster scanned pages.** Scanned pages attached to your release load noticeably faster, pages repeated from a recent release load almost immediately, and upside-down scans now read correctly.
- **Delay reporting.** Tap **Now** to stamp each event in UTC, add the cause, and copy a report that's ready to paste. Reports stay in **Delay history** after you clear your brief.
- **Clearer, more reliable briefs.** Preliminary flight plans are labeled, sections split across PDF pages come through, and the fuel calculator reads `85` as 85,000 lb.

<x-mail::image :src="asset('images/email/07-delay-report-flow.gif')" alt="Delay reporting on a phone: tap Now to stamp each event in UTC, and the saved report shows a 42-minute delay." />

### Your release, organized by task

Upload your flight release PDF, and the brief sorts it into the tasks you work through before departure:

- **Overview:** route, ramp fuel, MEL / CDL status, ETOPS time, and weight alerts at a glance.
- **Aircraft:** MEL / CDL items from the release, Maintenance Log details, and Weight & Balance with planned weights against structural limits.
- **Cockpit setup:** Flight Init values for ACARS, the FMS route with runways, SID, and STAR, and Jepp PD-Pro airports and coordinates.
- **En route:** Fuel Score waypoint tracking that works offline, ETOPS alternates and equal-time points, and METAR, TAF, and RAIM from the release.
- **Paperwork:** Envelope flight details and crew list, approved Slot Times, dispatcher Notes, and Delay reporting.

<x-mail::image :src="asset('images/email/01-overview.png')" alt="Flight header showing the flight number, aircraft type, tail, route, and block time." :width="320" />

<x-mail::image :src="asset('images/email/02-mels.png')" alt="MEL / CDL review listing two open MEL items with their reference numbers." />

<x-mail::image :src="asset('images/email/03-weight-and-balance.png')" alt="Weight & Balance showing planned zero-fuel weight at 94.1% of the aircraft's structural limit." />

<x-mail::button :url="route('flight-release.index')">
Open K4 Extractor
</x-mail::button>

As always, compare extracted details with your source flight release before relying on them. If something looks off, or you have an idea for what to build next, just reply. I read every message.

Dave

<x-slot:subcopy>
You're receiving this because you have a K4 Extractor account. [Unsubscribe from product updates]({{ $preferencesUrl }}). Account and security messages will still arrive.
</x-slot:subcopy>
</x-mail::message>
