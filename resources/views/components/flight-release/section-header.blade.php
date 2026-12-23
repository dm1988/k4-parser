@props([
    'title',
    'icon',
    'availability',
    'statusLabel' => null,
    'statusTone' => null,
    'hideTitleOnMobile' => false,
    'preliminary' => false,
])

@php
    $hasBadge = $preliminary || $statusTone !== null || $availability !== \App\Enums\FlightPlanTaskAvailability::Available;
@endphp

<header {{ $attributes->class([
    'flex flex-wrap items-start justify-between gap-3 border-b border-[#1B365D]/10 bg-[#F8F9FA] px-4 py-4 dark:border-slate-700 dark:bg-slate-800 sm:px-5',
    'max-lg:border-0 max-lg:p-0' => $hideTitleOnMobile && ! $hasBadge,
]) }}>
    <div @class([
        'min-w-0 items-center gap-3',
        'flex' => ! $hideTitleOnMobile,
        'sr-only lg:not-sr-only lg:flex' => $hideTitleOnMobile,
    ])>
        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#1B365D] text-[#C5A059] dark:bg-slate-950">
            <x-dynamic-component :component="'heroicon-o-'.$icon" class="h-5 w-5" />
        </span>
        <div class="min-w-0">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#4A5568] dark:text-slate-400">Task workspace</p>
            <h2 class="truncate text-lg font-bold text-[#1B365D] dark:text-slate-100">{{ $title }}</h2>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <x-flight-release.planning-qualifier :show="$preliminary" label="Preliminary planning data" />
        <x-flight-release.status :availability="$availability" :label="$statusLabel" :tone="$statusTone" />
    </div>
</header>
