<x-app-layout>
    <div class="mx-auto flex max-w-5xl flex-col gap-5 px-4 py-6 sm:px-6" data-flight-time-report>
        <x-reports.tabs current="flight-time" />

        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-[#1B365D] dark:text-slate-100">Flight time</h1>
                <p class="mt-1 text-sm text-[#4A5568] dark:text-slate-300">
                    <span class="font-mono font-semibold text-[#0B0E14] dark:text-slate-100" data-report-period>{{ $report->periodLabel }}</span>
                    · Confirmed logbook entries by UTC flight date. Durations are H:MM.
                </p>
            </div>
            @if ($report->hasEntries)
                <a href="{{ $exportHref }}" data-report-export class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-[#1B365D]/25 bg-white px-3 text-sm font-semibold text-[#1B365D] focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                    <x-heroicon-o-arrow-down-tray class="h-4 w-4" aria-hidden="true" />Download period CSV
                </a>
            @endif
        </header>

        <form method="GET" action="{{ route('reports.flight-time') }}" aria-label="Report period"
            class="flex flex-col gap-3 rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <ul class="flex flex-wrap gap-2" aria-label="Period shortcuts">
                @foreach ($report->presets as $preset)
                    <li>
                        <a href="{{ route('reports.flight-time', $preset['query']) }}" wire:navigate aria-current="{{ $preset['active'] ? 'true' : 'false' }}"
                            @class([
                                'inline-flex min-h-9 items-center rounded-full px-3 text-xs font-semibold focus-visible:ring-2 focus-visible:ring-[#C5A059]',
                                'bg-[#1B365D] text-white' => $preset['active'],
                                'bg-[#1B365D]/5 text-[#1B365D] hover:bg-[#1B365D]/10 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700' => ! $preset['active'],
                            ])>{{ $preset['label'] }}</a>
                    </li>
                @endforeach
            </ul>
            <div class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                <div>
                    <x-input-label for="report-date-from" value="From (UTC)" />
                    <x-text-input id="report-date-from" type="date" name="date_from" :value="old('date_from', $period['date_from'])" class="mt-1 block w-full font-mono" />
                    <x-input-error :messages="$errors->get('date_from')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="report-date-to" value="Through (UTC)" />
                    <x-text-input id="report-date-to" type="date" name="date_to" :value="old('date_to', $period['date_to'])" class="mt-1 block w-full font-mono" />
                    <x-input-error :messages="$errors->get('date_to')" class="mt-1" />
                </div>
                <x-primary-button class="min-h-11 justify-center">Show period</x-primary-button>
            </div>
        </form>

        <x-logbook.duplicates-notice :count="$duplicateCount" />

        <section aria-labelledby="report-totals-heading">
            <h2 id="report-totals-heading" class="sr-only">Totals</h2>
            <div class="grid gap-3 md:grid-cols-3">
                @foreach ($report->categories as $category)
                    <article data-report-category="{{ $category['key'] }}" class="flex flex-col gap-3 rounded-xl border border-[#1B365D]/15 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                        <header>
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-[#4A5568] dark:text-slate-400">{{ $category['label'] }} · {{ $category['entries'] }} {{ \Illuminate\Support\Str::plural('entry', $category['entries']) }}</h3>
                            <p class="mt-1 font-mono text-2xl font-bold text-[#1B365D] dark:text-slate-100" data-report-total>{{ $category['total'] }}</p>
                        </header>
                        @if ($category['entries'] === 0)
                            <p class="text-sm text-[#4A5568] dark:text-slate-400">No confirmed entries in this period.</p>
                        @else
                            @if ($category['breakdown'] !== [])
                                <ul class="flex flex-col gap-1 text-sm">
                                    @foreach ($category['breakdown'] as $part)
                                        <li class="flex justify-between gap-2" data-report-breakdown="{{ $part['label'] }}">
                                            <span class="text-[#4A5568] dark:text-slate-300">{{ $part['label'] }} · {{ $part['entries'] }}</span>
                                            <span class="font-mono text-[#0B0E14] dark:text-slate-200">{{ $part['total'] }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            @if ($category['details'] !== [])
                                <dl class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-1 border-t border-[#1B365D]/10 pt-2 text-sm dark:border-slate-800">
                                    @foreach ($category['details'] as $detail)
                                        <dt class="text-[#4A5568] dark:text-slate-400">{{ $detail['label'] }}</dt>
                                        <dd class="text-end font-mono text-[#0B0E14] dark:text-slate-200">{{ $detail['value'] }}</dd>
                                    @endforeach
                                </dl>
                            @endif
                            @if ($category['untimed'] > 0)
                                <p class="text-xs text-amber-900 dark:text-amber-200" data-report-untimed>{{ $category['untimed'] }} {{ \Illuminate\Support\Str::plural('entry', $category['untimed']) }} without a recorded total {{ $category['untimed'] === 1 ? 'is' : 'are' }} not included in the total.</p>
                            @endif
                        @endif
                    </article>
                @endforeach
            </div>
        </section>

        <section aria-labelledby="report-entries-heading" class="flex flex-col gap-2">
            <h2 id="report-entries-heading" class="text-sm font-semibold text-[#4A5568] dark:text-slate-300">
                {{ trans_choice('{0} No confirmed entries|{1} :count confirmed entry|[2,*] :count confirmed entries', $revisions->total(), ['count' => $revisions->total()]) }}
            </h2>
            <ul class="flex flex-col gap-2">
                @forelse ($rows as $row)
                    <li data-report-entry="{{ $row['id'] }}" class="grid gap-1 rounded-xl border border-[#1B365D]/15 bg-white p-3 sm:grid-cols-[8rem_minmax(0,1fr)_auto] sm:items-center dark:border-slate-700 dark:bg-slate-900">
                        <span class="font-mono text-sm text-[#0B0E14] dark:text-slate-200">{{ $row['date'] }}</span>
                        <span class="min-w-0">
                            <a href="{{ $row['entryHref'] }}" wire:navigate class="block truncate rounded font-mono font-semibold text-[#1B365D] underline-offset-2 hover:underline focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-100">{{ $row['title'] }}</a>
                            <span class="block text-xs text-[#4A5568] dark:text-slate-400">
                                {{ $row['detail'] }}
                                @if ($row['revision'] > 1) · Revision {{ $row['revision'] }}@endif
                                @if ($row['scheduleHref']) · <a href="{{ $row['scheduleHref'] }}" class="rounded font-semibold text-[#1B365D] underline underline-offset-2 focus-visible:ring-2 focus-visible:ring-[#C5A059] dark:text-slate-200">Schedule</a>@endif
                            </span>
                            @if ($row['amending'])
                                <span class="mt-1 block text-xs text-amber-900 dark:text-amber-200">Amendment in progress · counted as confirmed revision {{ $row['revision'] }}</span>
                            @endif
                        </span>
                        <span class="font-mono text-sm text-[#0B0E14] sm:text-end dark:text-slate-200">{{ $row['total'] ?? 'No total' }}</span>
                    </li>
                @empty
                    <li class="rounded-xl bg-white p-5 text-sm text-[#4A5568] dark:bg-slate-900 dark:text-slate-300">
                        No confirmed logbook entries fall in this period. Choose another period, or <a href="{{ route('logbook.index') }}" wire:navigate class="font-semibold text-[#1B365D] underline underline-offset-2 dark:text-slate-200">open your Logbook</a> to confirm drafts and add entries.
                    </li>
                @endforelse
            </ul>
            {{ $revisions->links() }}
        </section>
    </div>
</x-app-layout>
