<section aria-labelledby="month-summary-heading" data-month-summary class="rounded-xl border border-slate-200 bg-white p-4 text-sm dark:border-slate-700 dark:bg-slate-900">
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <h2 id="month-summary-heading" class="flex flex-wrap items-baseline gap-x-2 font-semibold">
            Month at a glance
            <span class="text-sm font-normal text-[#4A5568] dark:text-slate-400">{{ $summary->monthLabel }}</span>
        </h2>
        <p class="text-xs text-[#4A5568] dark:text-slate-400">Planned times, UTC. Not a duty or rest check.</p>
    </div>
    @if ($summary->isEmpty)
        <p class="mt-2 text-[#4A5568] dark:text-slate-300">No scheduled assignments in {{ $summary->monthLabel }}.</p>
    @else
        <dl class="mt-3 grid grid-cols-2 gap-y-4 sm:grid-cols-4 lg:grid-cols-6">
            <div class="col-span-full flex flex-col justify-center rounded-lg bg-[#1B365D] px-4 py-3 text-white lg:col-span-2">
                <dt class="text-xs font-semibold text-blue-100">Scheduled flight time</dt>
                <dd class="mt-1">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-2">
                        <span class="font-mono text-3xl font-semibold tracking-tight">{{ $summary->flightTime }}</span>
                        <span class="text-sm text-blue-100">{{ $summary->operatingFlights }}</span>
                    </div>
                    @if ($progress = $summary->flightProgress)
                        <progress class="mt-2 block h-1.5 w-full appearance-none overflow-hidden rounded-full border-0 bg-white/20 [&::-moz-progress-bar]:bg-[#C5A059] [&::-webkit-progress-bar]:bg-transparent [&::-webkit-progress-value]:bg-[#C5A059]"
                            value="{{ $progress['completedMinutes'] }}" max="{{ $progress['totalMinutes'] }}"
                            aria-label="Scheduled flight time completed" aria-valuetext="{{ $progress['completed'] }} of {{ $summary->flightTime }}">
                        </progress>
                        <div class="mt-2 flex flex-wrap justify-between gap-x-2 text-xs text-blue-100">
                            <span><strong class="font-mono font-semibold text-white">{{ $progress['completed'] }}</strong> completed</span>
                            <span><strong class="font-mono font-semibold text-white">{{ $progress['remaining'] }}</strong> remaining</span>
                        </div>
                    @endif
                    @foreach ($summary->flightNotes as $note)
                        <span class="mt-1 block text-xs text-blue-100">{{ $note }}</span>
                    @endforeach
                </dd>
            </div>
            @foreach ($summary->metrics as $metric)
                <div @class(['min-w-0 border-slate-200 px-3 lg:py-3 lg:pl-5 dark:border-slate-700', 'border-l' => $loop->even, 'sm:border-l' => ! $loop->first])>
                    <dt class="text-xs font-semibold text-[#4A5568] dark:text-slate-300">{{ $metric['label'] }}</dt>
                    <dd class="mt-1 space-y-1">
                        <span class="block font-mono text-2xl font-semibold tracking-tight text-[#1B365D] dark:text-slate-100">{{ $metric['value'] }}</span>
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
