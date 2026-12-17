@props(['strip', 'isWarning'])

{{-- The finding's text states the same times and durations. --}}
<div aria-hidden="true" class="max-w-2xl">
    <div class="relative h-7 overflow-hidden rounded-sm bg-[#E9F0F8] dark:bg-slate-800">
        @foreach ($strip['days'] as $day)
            <span class="absolute inset-y-0 w-px bg-[#1B365D]/20 dark:bg-slate-600" style="left: {{ $day['left'] }}%"></span>
        @endforeach
        @foreach ($strip['segments'] as $segment)
            <span @class([
                'absolute',
                'inset-y-1.5 bg-[#1B365D] dark:bg-slate-400' => $segment['kind'] === 'duty',
                'inset-y-0 border-x-2' => $segment['kind'] === 'measured',
                'border-rose-700 bg-rose-500/35 dark:border-rose-400' => $segment['kind'] === 'measured' && $isWarning,
                'border-amber-700 bg-amber-500/35 dark:border-amber-400' => $segment['kind'] === 'measured' && ! $isWarning,
            ]) style="left: {{ $segment['left'] }}%; width: {{ $segment['width'] }}%"></span>
        @endforeach
        @if ($strip['marker'] !== null)
            <span class="absolute inset-y-0 w-0.5 bg-[#0B0E14] ring-2 ring-white dark:bg-white dark:ring-slate-900" style="left: {{ $strip['marker'] }}%"></span>
        @endif
    </div>
    <div class="relative mt-1 h-4 font-mono text-[11px] text-[#4A5568] dark:text-slate-400">
        @foreach ($strip['days'] as $day)
            @if ($day['left'] < 90)
                <span class="absolute whitespace-nowrap" style="left: {{ $day['left'] }}%">{{ $day['label'] }}</span>
            @endif
        @endforeach
    </div>
    <p class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-[#4A5568] dark:text-slate-400">
        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-4 bg-[#1B365D] dark:bg-slate-400"></span>Duty</span>
        <span class="inline-flex items-center gap-1.5"><span @class(['h-3 w-4 border-x-2', 'border-rose-700 bg-rose-500/35 dark:border-rose-400' => $isWarning, 'border-amber-700 bg-amber-500/35 dark:border-amber-400' => ! $isWarning])></span>{{ $strip['measuredLabel'] }}</span>
        @if ($strip['marker'] !== null)
            <span class="inline-flex items-center gap-1.5"><span class="h-3 w-0.5 bg-[#0B0E14] dark:bg-white"></span>{{ $strip['markerLabel'] }}</span>
        @endif
        <span>Days start at 0000 Z</span>
    </p>
</div>
