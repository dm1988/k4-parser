@props(['validity'])

<section aria-labelledby="schedule-checks-heading" class="overflow-hidden rounded-md border border-[#1B365D]/15 dark:border-slate-700">
    <div class="px-4 py-3">
        <h3 id="schedule-checks-heading" class="text-base font-semibold text-[#1B365D] dark:text-slate-100">Schedule checks</h3>
        <p class="mt-1 text-sm text-[#4A5568] dark:text-slate-300">{{ $validity->summary }}</p>
        @if ($validity->hiddenEventsLabel)
            <p class="mt-1 text-sm text-[#4A5568] dark:text-slate-300">{{ $validity->hiddenEventsLabel }}</p>
        @endif
    </div>

    @if ($validity->findings !== [])
        <ul class="divide-y divide-[#1B365D]/10 border-t border-[#1B365D]/10 dark:divide-slate-700 dark:border-slate-700">
            @foreach ($validity->findings as $finding)
                <li wire:key="{{ $finding->id }}"><x-extract.validity-finding :finding="$finding" /></li>
            @endforeach
        </ul>
    @endif

    @if ($validity->gaps !== [])
        <details wire:ignore.self class="group border-t border-[#1B365D]/10 dark:border-slate-700">
            <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-4 py-2 text-sm font-medium text-[#1B365D] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[#C5A059] dark:text-slate-200 [&::-webkit-details-marker]:hidden">
                <span>What these checks could not confirm ({{ count($validity->gaps) }})</span>
                <x-heroicon-o-chevron-down class="h-4 w-4 shrink-0 group-open:rotate-180" aria-hidden="true" />
            </summary>
            <ul class="max-w-prose list-disc space-y-2 pb-4 pl-9 pr-4 text-sm text-[#4A5568] marker:text-[#C5A059] dark:text-slate-300">
                @foreach ($validity->gaps as $gap)
                    <li>{{ $gap }}</li>
                @endforeach
            </ul>
        </details>
    @endif

    @if ($validity->isEvaluated)
        <p class="border-t border-[#1B365D]/10 bg-[#F8F9FA] px-4 py-3 text-xs leading-relaxed text-[#4A5568] dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
            Advisory only. These checks use the 2021 Kalitta Air pilot agreement. Later amendments have not been checked, and FAR limits are not evaluated. They do not confirm that a schedule is legal.
        </p>
    @endif
</section>
