<section aria-labelledby="month-summary-heading" data-month-summary class="rounded-xl border border-slate-200 bg-white p-4 text-sm dark:border-slate-700 dark:bg-slate-900">
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <h2 id="month-summary-heading" class="font-semibold">Month at a glance</h2>
        <p class="text-xs text-[#4A5568] dark:text-slate-400">Planned times, UTC. Not a duty or rest check.</p>
    </div>
    @if ($summary->isEmpty)
        <p class="mt-2 text-[#4A5568] dark:text-slate-300">No scheduled assignments in {{ $summary->monthLabel }}.</p>
    @else
        <dl class="mt-3 grid grid-cols-2 gap-x-6 gap-y-4 sm:grid-cols-4">
            <div class="col-span-full">
                <dt class="text-xs font-semibold text-[#4A5568] dark:text-slate-400">Scheduled flight time</dt>
                <dd class="mt-1 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <span class="font-mono text-3xl font-semibold tracking-tight text-[#1B365D] dark:text-slate-100">{{ $summary->flightTime }}</span>
                    <span class="text-[#4A5568] dark:text-slate-300">{{ $summary->flightDetails }}</span>
                </dd>
            </div>
            @foreach ($summary->metrics as $metric)
                <div class="min-w-0">
                    <dt class="text-xs font-semibold text-[#4A5568] dark:text-slate-400">{{ $metric['label'] }}</dt>
                    <dd class="mt-1">
                        <span class="font-mono text-base font-semibold text-[#0B0E14] dark:text-slate-200">{{ $metric['value'] }}</span>
                        @foreach ($metric['notes'] as $note)
                            <span class="block text-xs text-[#4A5568] dark:text-slate-400">{{ $note }}</span>
                        @endforeach
                    </dd>
                </div>
            @endforeach
        </dl>
        @if ($summary->coverageWarning !== null)
            <p class="mt-3 border-t border-slate-200 pt-3 text-xs text-[#4A5568] dark:border-slate-700 dark:text-slate-400">{{ $summary->coverageWarning }}</p>
        @endif
    @endif
</section>
