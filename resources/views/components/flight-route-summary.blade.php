@props(['departure', 'destination', 'departureDate', 'departureTime', 'arrivalDate', 'arrivalTime', 'duration', 'badge' => null])

<div {{ $attributes->class(['flex w-full min-w-0']) }}>
    <div class="shrink-0 text-left">
        <p class="font-mono text-xl font-black tracking-[0.06em] text-[#1B365D] dark:text-slate-100 sm:text-2xl">
            {{ $departure }}
        </p>
        <p class="text-xs font-bold uppercase tracking-[0.1em] text-[#4A5568] dark:text-slate-400">
            {{ $departureDate ?? 'Date not present' }}
        </p>
        <p class="font-mono text-xs font-bold text-blue-700 dark:text-blue-300">
            @if ($departureTime)
                {{ $departureTime }}<span class="text-xs">z</span>
            @else
                Time not present
            @endif
        </p>
    </div>

    <div class="flex min-w-12 flex-1 flex-col items-center gap-1.5">
        {{ $slot }}
        @if ($duration)
            <p class="font-mono text-xs font-bold uppercase tracking-[0.12em] text-[#4A5568] dark:text-slate-400">{{ $duration }}</p>
        @endif
        <div class="flex w-full items-center" aria-hidden="true">
            <div class="h-px flex-1 bg-[#1B365D]/20 dark:bg-slate-600"></div>
            <div class="h-2.5 w-2.5 shrink-0 rounded-full border-2 border-[#C5A059] bg-white dark:bg-slate-800"></div>
            <div class="h-px flex-1 bg-[#1B365D]/20 dark:bg-slate-600"></div>
        </div>
        @if ($badge)
            <span class="inline-flex rounded-full bg-[#C5A059]/20 px-2 py-0.5 font-mono text-xs font-bold text-[#1B365D] dark:bg-[#C5A059]/15 dark:text-[#E7C873]">
                {{ $badge }}
            </span>
        @endif
    </div>

    <div class="shrink-0 text-right">
        <p class="font-mono text-xl font-black tracking-[0.06em] text-[#1B365D] dark:text-slate-100 sm:text-2xl">
            {{ $destination }}
        </p>
        <p class="text-xs font-bold uppercase tracking-[0.1em] text-[#4A5568] dark:text-slate-400">
            {{ $arrivalDate ?? 'Arrival' }}
        </p>
        <p class="font-mono text-xs font-bold text-blue-700 dark:text-blue-300">
            @if ($arrivalTime)
                {{ $arrivalTime }}<span class="text-xs">z</span>
            @else
                {{ $arrivalDate ? 'Time not present' : 'Not recorded' }}
            @endif
        </p>
    </div>
</div>
