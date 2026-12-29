<div wire:key="card-{{ $entry['id'] }}-{{ $entry['revision'] }}" class="my-2 min-w-0 space-y-3 sm:col-span-2">
    @if ($card['flight'])
        <x-extract.flight-card :model="\App\View\Models\Extract\FlightCardViewModel::fromFlight($card['flight'], enableDutyDownload: false)" :expanded="true" :duty-href="$card['dutyHref']" />
    @endif
    <div class="grid gap-2 text-sm sm:grid-cols-2">
        @if (!$card['flight'])
            <x-extract.detail-card label="Schedule (UTC)">{{ $day['date'] }} · {{ $entry['time'] }}</x-extract.detail-card>
        @endif
        @foreach ([
            'duration' => 'Duration', 'tail_number' => 'Tail number', 'hotel' => 'Hotel', 'layover_duration' => 'Layover duration', 'activity_code' => 'Activity',
            'duty_station' => 'Duty station', 'airline_name' => 'Airline', 'position' => 'Position',
            'local_start' => 'Local start', 'local_end' => 'Local end',
            'duty_utc_start' => 'Report (UTC)', 'duty_utc_end' => 'Release (UTC)',
            'slot_times_utc' => 'Slots (UTC)', 'slot_times_local' => 'Slots (local)',
            ...($card['flight'] ? [] : ['aircraft' => 'Aircraft', 'crew_count' => 'Total crew',
                'operating_crew_count' => 'Operating', 'deadheading_crew_count' => 'Deadheading',
                'duty_local_start' => 'Local report', 'duty_local_end' => 'Local release']),
        ] as $key => $label)
            @if (isset($card['details'][$key]))
                <x-extract.detail-card :label="$label">{{ implode(' · ', (array) $card['details'][$key]) }}</x-extract.detail-card>
            @endif
        @endforeach
    </div>
    @if (!$card['flight'] && !empty($card['details']['crew']))
        <x-extract.flight-card.accordion icon="heroicon-o-user-group" title="Crew" :open="true">
            @foreach ($card['details']['crew'] as $member)
                <x-extract.detail-card :label="$member['role'] ?? 'Crew'">{{ $member['name'] ?? 'Unknown' }}</x-extract.detail-card>
            @endforeach
        </x-extract.flight-card.accordion>
    @endif
</div>
