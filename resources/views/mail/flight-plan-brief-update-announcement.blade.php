<x-mail::message>
# Faster scanned pages, and delay reports that build as you go

Hi {{ filled($recipientName) ? \Illuminate\Support\Str::before($recipientName, ' ') : 'there' }},

The Flight Plan Brief now reads your flight release faster, and there's a new tool for the part of the day nobody enjoys: writing up a delay.

### Faster briefs, especially scanned pages

Scanned pages, such as attached notices and AICs, are the slow part of most releases. We rebuilt how the brief reads them.

- **Scanned pages load noticeably faster.**
- **Pages already read in a recent release load almost immediately.** Many attachments, like the Hong Kong AICs, repeat from release to release.
- **Upside-down scans now read correctly.** Pages scanned upside down are detected and flipped automatically.

### New: Delay reporting

When a delay starts, open **Delay reporting** from your loaded brief:

- Tap **Now** to stamp each event in UTC as it happens, from logbook received to the new TLR.
- Record when the delay started and ended. The duration is calculated for you.
- Add the cause and what you did about it. Everything saves as you type.
- Tap **Generate report text**, then **Copy report text**, and paste it wherever it needs to go.

Every report stays in **Delay history**, even after you clear or replace your brief. Here's a finished report (sample flight):

```
Flight delay report
All times UTC
Flight: CKS241
Flight date: 2026-11-28
Tail: N000XX
Departure: PANC
Destination: KORD
Scheduled departure (UTC): 2026-11-28 14:30z

Recorded event timeline:
2026-11-28 14:10z — New payload received
2026-11-28 14:25z — New recall / flight plan
2026-11-28 14:40z — New TLR

Delay started: 2026-11-28 14:30z
Delay ended: 2026-11-28 15:12z
Delay duration: 42 min (entered delay start/end interval)

Delay cause:
Late payload change required a recall flight plan and a new TLR.
```

### Also new

- **Preliminary flight plans are clearly labeled.** Their planning fuel and weight figures are marked so they aren't mistaken for the final release.
- **More reliable reading.** Flight plan sections split across PDF pages now come through correctly.
- **A smarter fuel calculator.** Type `85` for 85,000 lb, or `85000` for an exact figure. Your inputs survive reloads.

<x-mail::button :url="route('flight-release.index')">
Open K4 Extractor
</x-mail::button>

As always, compare extracted details with your source flight release before relying on them. If something looks off, or you have an idea for what to build next, just reply. I read every message.

Dave

<x-slot:subcopy>
You're receiving this because you have a K4 Extractor account. [Unsubscribe from product updates]({{ $preferencesUrl }}). Account and security messages will still arrive.
</x-slot:subcopy>
</x-mail::message>
