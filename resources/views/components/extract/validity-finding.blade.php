@props(['finding'])

<details id="{{ $finding->id }}" wire:ignore.self class="group scroll-mt-24" @if ($finding->isWarning) open @endif>
    <summary class="flex cursor-pointer list-none items-start gap-3 px-4 py-3 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[#C5A059] [&::-webkit-details-marker]:hidden">
        <x-dynamic-component :component="$finding->icon" aria-hidden="true" @class([
            'mt-0.5 h-5 w-5 shrink-0',
            'text-rose-700 dark:text-rose-400' => $finding->isWarning,
            'text-amber-700 dark:text-amber-400' => ! $finding->isWarning,
        ]) />
        <span class="min-w-0 flex-1">
            <span @class([
                'block text-sm font-semibold',
                'text-rose-700 dark:text-rose-300' => $finding->isWarning,
                'text-amber-800 dark:text-amber-300' => ! $finding->isWarning,
            ])>{{ $finding->title }}</span>
            <span class="mt-0.5 block text-sm text-[#0B0E14] dark:text-slate-100">
                {{ $finding->measure }}@if ($finding->difference), <strong class="font-semibold">{{ $finding->difference }}</strong>@endif
            </span>
        </span>
        <x-heroicon-o-chevron-down class="mt-1 h-4 w-4 shrink-0 text-[#4A5568] group-open:rotate-180 dark:text-slate-400" aria-hidden="true" />
    </summary>

    <div class="space-y-4 px-4 pb-5 sm:pl-12">
        @if ($finding->strip)
            <x-extract.duty-strip :strip="$finding->strip" :is-warning="$finding->isWarning" />
        @endif

        <p class="max-w-prose text-sm text-[#0B0E14] dark:text-slate-200">{{ $finding->explanation }}</p>

        <dl class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-[auto_1fr] sm:gap-y-3 [&>dd]:mb-2 sm:[&>dd]:mb-0">
            <dt class="font-medium text-[#4A5568] dark:text-slate-400">Time range (UTC)</dt>
            <dd class="space-y-1 font-mono text-[#0B0E14] dark:text-slate-100">
                @foreach ($finding->intervals as $interval)
                    <p>{{ $interval['range'] }} <span class="whitespace-nowrap text-[#4A5568] dark:text-slate-400">({{ $interval['measured'] }})</span></p>
                @endforeach
            </dd>
            <dt class="font-medium text-[#4A5568] dark:text-slate-400">Limit</dt>
            <dd class="text-[#0B0E14] dark:text-slate-100">{{ $finding->required }}</dd>
            <dt class="font-medium text-[#4A5568] dark:text-slate-400">What to verify</dt>
            <dd class="max-w-prose text-[#0B0E14] dark:text-slate-100">{{ $finding->verify }}</dd>
            <dt class="font-medium text-[#4A5568] dark:text-slate-400">Agreement</dt>
            <dd class="text-[#0B0E14] dark:text-slate-100">{{ $finding->citation }}</dd>
            @if ($finding->events !== [])
                <dt class="font-medium text-[#4A5568] dark:text-slate-400">Events</dt>
                <dd>
                    <ul class="space-y-1">
                        @foreach ($finding->events as $event)
                            <li>
                                @if ($event['isVisible'])
                                    <a href="#schedule-event-{{ $event['key'] }}" class="rounded-sm text-[#1B365D] underline decoration-[#C5A059] underline-offset-4 hover:decoration-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C5A059] dark:text-slate-100">{{ $event['label'] }}</a>
                                @else
                                    <span class="text-[#4A5568] dark:text-slate-300">{{ $event['label'] }} (not in the list below)</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </dd>
            @endif
        </dl>
    </div>
</details>
