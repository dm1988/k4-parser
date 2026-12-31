<div class="mx-auto flex max-w-4xl flex-col gap-5 px-4 py-6 sm:px-6" data-schedule-import-receipt>
    <header>
        <h1 class="text-2xl font-bold text-[#1B365D] dark:text-slate-100">Import saved</h1>
        <p class="mt-1 wrap-anywhere font-mono text-sm text-[#4A5568] dark:text-slate-300">{{ $import->label }}</p>
    </header>

    <div class="flex flex-wrap items-center gap-3">
        @if ($next)
            <a href="{{ route('schedule.imports.roster', ['parseKey' => $next['parse_key']]) }}" data-review-next
                class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-[#C5A059] px-4 text-sm font-semibold text-[#0B0E14] hover:bg-[#d3b271] focus-visible:ring-2 focus-visible:ring-[#C5A059] focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900">
                <span class="wrap-anywhere">Review next: {{ $next['filename'] }}</span>
            </a>
        @endif
        @if ($canImportRoster)
            <a href="{{ route('schedule.imports.create') }}" data-import-another
                @class(['inline-flex min-h-11 items-center gap-2 rounded-lg px-4 text-sm font-semibold focus-visible:ring-2 focus-visible:ring-[#C5A059]',
                    'bg-[#C5A059] text-[#0B0E14] hover:bg-[#d3b271]' => ! $next, 'border border-[#1B365D]/30 text-[#1B365D] dark:border-slate-600 dark:text-slate-100' => $next])>
                <x-heroicon-o-arrow-up-tray class="size-4" aria-hidden="true" />Import another roster
            </a>
        @endif
        <a href="{{ route('schedule.index', array_filter(['month' => $import->coverage_starts_on?->format('Y-m')])) }}"
            class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-[#1B365D] px-4 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-[#C5A059]">
            <x-heroicon-o-calendar-days class="size-4" aria-hidden="true" />View updated schedule
        </a>
    </div>

    @if ($canImportRoster)
        <livewire:roster-import-queue-panel :current="$import->public_id" />
    @endif

    <section aria-labelledby="receipt-heading" class="rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
        <h2 id="receipt-heading" class="font-semibold text-[#0B0E14] dark:text-slate-100">Receipt</h2>
        <dl class="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
            @foreach ([
                'Source' => $import->label,
                'Saved' => ($import->created_at?->utc()->format('M j, Y H:i') ?? '').' UTC',
                'Coverage' => $import->coverage_starts_on === null ? 'Not recorded' : $import->coverage_starts_on->format('M j, Y').' – '.$import->coverage_ends_on?->format('M j, Y'),
                'Treated as' => $import->completeness->label(),
            ] as $label => $value)
                <div>
                    <dt class="text-xs text-[#4A5568] dark:text-slate-400">{{ $label }}</dt>
                    <dd class="wrap-anywhere text-[#0B0E14] dark:text-slate-200">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
        <dl class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-5" aria-label="Outcome counts">
            @foreach ($counts as [$label, $count])
                <div class="rounded-lg bg-[#F8F9FA] p-3 dark:bg-slate-800">
                    <dt class="text-xs text-[#4A5568] dark:text-slate-400">{{ $label }}</dt>
                    <dd class="font-mono text-xl font-semibold text-[#1B365D] dark:text-slate-100">{{ $count }}</dd>
                </div>
            @endforeach
        </dl>
        @if ($combined > 0)
            <p class="mt-3 text-sm text-[#4A5568] dark:text-slate-300">{{ $combined }} duplicate {{ Str::plural('assignment', $combined) }} combined.</p>
        @endif
        @if ($import->failed_source_count > 0)
            <p class="mt-3 text-sm text-amber-800 dark:text-amber-300">{{ $import->failed_source_count }} uploaded {{ Str::plural('file', $import->failed_source_count) }} could not be read. Assignments missing from this import were left as they were.</p>
        @endif
    </section>

    <section aria-labelledby="receipt-changes-heading" class="rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
        <h2 id="receipt-changes-heading" class="font-semibold text-[#0B0E14] dark:text-slate-100">What this import changed</h2>
        @if ($changeGroups === null)
            <p class="mt-2 text-sm text-[#4A5568] dark:text-slate-300">This import was saved before individual changes were recorded.</p>
        @elseif ($changeGroups === [])
            <p class="mt-2 text-sm text-[#4A5568] dark:text-slate-300">Your schedule already matched this file.</p>
        @else
            @foreach ($changeGroups as $label => $changes)
                <h3 class="mt-4 text-sm font-semibold text-[#1B365D] dark:text-slate-200">{{ $label }} · {{ count($changes) }}</h3>
                <ul class="mt-1 divide-y divide-slate-200 font-mono text-xs text-[#0B0E14] dark:divide-slate-700 dark:text-slate-200">
                    @foreach ($changes as $change)
                        <li class="py-2">
                            {{ $change['assignment'] }}
                            @foreach ($change['details'] as $detail)<span class="block text-[#4A5568] dark:text-slate-400">{{ $detail }}</span>@endforeach
                        </li>
                    @endforeach
                </ul>
            @endforeach
        @endif
    </section>
</div>
